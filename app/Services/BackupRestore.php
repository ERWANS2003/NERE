<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Demandes de restauration des sauvegardes de l'intranet et du site web.
 *
 * L'application ne restaure rien elle-même : elle n'a pas accès aux archives
 * (dossier réservé aux administrateurs et à SYSTEM). Elle dépose une demande
 * dans storage/app/restauration, exécutée par une tâche planifiée SYSTEM :
 * - intranet : scripts/sauvegarde/Traiter-Restauration-Intranet.ps1, qui lit ce dossier ;
 * - site : scripts/sauvegarde/site/Traiter-Restauration-Site.ps1 sur OUA-NM-WEBSITE,
 *   qui passe par l'API (WebsiteRestoreController).
 * Les tâches y écrivent aussi la liste des archives et l'état de la restauration.
 * Le dossier est exclu des sauvegardes et de la remise des fichiers.
 */
class BackupRestore
{
    public const TARGETS = ['intranet' => 'Intranet', 'site' => 'Site web'];

    public const ELEMENTS = ['base', 'fichiers', 'env'];

    /** Une demande non prise en charge dans ce délai n'est plus exécutée. */
    public const EXPIRY_MINUTES = 30;

    /** Au-delà, une restauration « en cours » est considérée comme interrompue. */
    private const RUNNING_HOURS = 3;

    public function directory(): string
    {
        return storage_path('app/restauration');
    }

    /** @return array{verifie_le: ?string, archives: list<array{nom: string, date: ?string, taille_mo: ?float}>} */
    public function inventory(string $target): array
    {
        $data = $this->read($target, 'archives');
        $archives = collect($data['archives'] ?? [])
            ->filter(fn ($a) => is_array($a) && is_string($a['nom'] ?? null) && $this->validArchiveName($target, $a['nom']))
            ->map(fn (array $a) => [
                'nom' => $a['nom'],
                'date' => $this->archiveDate($a['nom'])?->toIso8601String(),
                'taille_mo' => isset($a['taille_mo']) ? (float) $a['taille_mo'] : null,
            ])
            ->sortByDesc('nom')
            ->values()
            ->all();

        return ['verifie_le' => $data['verifie_le'] ?? null, 'archives' => $archives];
    }

    /** @param list<array<string, mixed>> $archives */
    public function storeInventory(string $target, array $archives): void
    {
        $this->write($target, 'archives', ['verifie_le' => now()->toIso8601String(), 'archives' => $archives]);
    }

    /** Demande en attente d'exécution, ou null (une demande expirée n'est plus rendue). */
    public function pendingRequest(string $target): ?array
    {
        $request = $this->read($target, 'demande');

        if ($request === null || Carbon::parse($request['demande_le'])->lt(now()->subMinutes(self::EXPIRY_MINUTES))) {
            return null;
        }

        return $request;
    }

    /** Demande déposée mais jamais prise en charge par la tâche planifiée. */
    public function expiredRequest(string $target): ?array
    {
        $request = $this->read($target, 'demande');

        return $request !== null && $this->pendingRequest($target) === null ? $request : null;
    }

    /** Dernière restauration exécutée ou en cours. */
    public function lastRun(string $target): ?array
    {
        return $this->read($target, 'etat');
    }

    public function isBusy(string $target): bool
    {
        $run = $this->lastRun($target);

        return $this->pendingRequest($target) !== null
            || (($run['statut'] ?? null) === 'en_cours'
                && Carbon::parse($run['debut'] ?? $run['demande_le'])->gt(now()->subHours(self::RUNNING_HOURS)));
    }

    /** @param list<string> $elements */
    public function submit(string $target, string $archive, array $elements, bool $safetyBackup, User $user): array
    {
        $request = [
            'id' => (string) Str::uuid(),
            'cible' => $target,
            'archive' => $archive,
            'elements' => array_values(array_intersect(self::ELEMENTS, $elements)),
            'sauvegarde_avant' => $safetyBackup,
            'demande_par' => $user->name,
            'demande_le' => now()->toIso8601String(),
            'statut' => 'demandee',
        ];
        $this->write($target, 'demande', $request);

        return $request;
    }

    public function cancel(string $target): bool
    {
        return @unlink($this->path($target, 'demande'));
    }

    /** État envoyé par la tâche du serveur du site. */
    public function storeRun(string $target, array $run): void
    {
        $request = $this->read($target, 'demande');
        if ($request !== null && $request['id'] === $run['id']) {
            @unlink($this->path($target, 'demande'));
            $run += array_intersect_key($request, array_flip(['archive', 'elements', 'sauvegarde_avant', 'demande_par', 'demande_le']));
        } else {
            $previous = $this->lastRun($target);
            if (($previous['id'] ?? null) !== $run['id']) {
                return;
            }
            $run += $previous;
        }

        $this->write($target, 'etat', $run);
    }

    public function validArchiveName(string $target, string $name): bool
    {
        return array_key_exists($target, self::TARGETS)
            && preg_match('/^'.$target.'_\d{8}_\d{6}\.zip$/', $name) === 1;
    }

    public function archiveDate(string $name): ?Carbon
    {
        return preg_match('/_(\d{8}_\d{6})\.zip$/', $name, $m) === 1
            ? Carbon::createFromFormat('Ymd_His', $m[1])
            : null;
    }

    private function path(string $target, string $kind): string
    {
        return $this->directory().DIRECTORY_SEPARATOR."{$target}-{$kind}.json";
    }

    private function read(string $target, string $kind): ?array
    {
        $path = $this->path($target, $kind);
        if (! is_file($path)) {
            return null;
        }

        // Les scripts PowerShell 5.1 peuvent écrire un BOM.
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path)), true);

        return is_array($data) ? $data : null;
    }

    private function write(string $target, string $kind, array $data): void
    {
        if (! is_dir($this->directory())) {
            mkdir($this->directory(), 0775, true);
        }
        file_put_contents($this->path($target, $kind), json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
