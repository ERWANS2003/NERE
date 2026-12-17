<?php

namespace App\Http\Controllers\Intranet;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SuggestTicketTriage;
use App\Models\Department;
use App\Models\KnowledgeArticle;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Services\TicketAiTriage;
use App\Services\TicketSlaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $department = $this->itDepartment();
        $user = $request->user();
        $isAgent = $user->canHandleIn($department->id);

        $query = Ticket::query()
            ->with(['requester', 'assignee'])
            ->where('department_id', $department->id);

        if (! $isAgent) {
            $query->where('requester_id', $user->id);
        }

        if ($request->filled('status') && TicketStatus::tryFrom($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('priority') && TicketPriority::tryFrom($request->string('priority')->toString())) {
            $query->where('priority', $request->string('priority')->toString());
        }

        if ($isAgent) {
            match ($request->string('assignee')->toString()) {
                'me' => $query->where('assignee_id', $user->id),
                'none' => $query->whereNull('assignee_id'),
                default => null,
            };
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            // whereLike : insensible a la casse sur PostgreSQL (ilike), comme en SQLite.
            $query->where(fn ($tickets) => $tickets
                ->whereLike('number', "%{$search}%")
                ->orWhereLike('subject', "%{$search}%"));
        }

        $tickets = $query->latest()->paginate(20)->withQueryString();

        return view('intranet.tickets.index', [
            'tickets' => $tickets,
            'isAgent' => $isAgent,
            'canDelete' => $user->is_super_admin || $user->canManageDepartment($department->id),
            'statuses' => TicketStatus::options(),
            'priorities' => TicketPriority::options(),
            'filtered' => collect($request->only(['search', 'status', 'priority', 'assignee']))->filter(fn ($value) => filled($value))->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $category = $request->query('category');
        $selectedCategory = is_string($category) && TicketCategory::tryFrom($category)
            ? $category
            : null;
        $suggestedArticles = KnowledgeArticle::query()
            ->published()
            ->withCount([
                'feedback as helpful_count' => fn ($feedback) => $feedback->where('knowledge_article_feedback.helpful', true),
            ])
            ->when(
                $selectedCategory,
                fn ($articles) => $articles->orderByRaw('CASE WHEN category = ? THEN 0 ELSE 1 END', [$selectedCategory])
            )
            ->orderByDesc('helpful_count')
            ->orderBy('title')
            ->limit(4)
            ->get();

        return view('intranet.tickets.create', [
            'categories' => TicketCategory::options(),
            'priorities' => TicketPriority::options(),
            'selectedCategory' => $selectedCategory,
            'suggestedArticles' => $suggestedArticles,
        ]);
    }

    public function store(Request $request, TicketSlaService $ticketSlaService): RedirectResponse
    {
        $department = $this->itDepartment();

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'attachments' => ['sometimes', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:20480', 'mimes:pdf,png,jpg,jpeg,txt,doc,docx,xls,xlsx'],
        ]);

        $ticket = DB::transaction(function () use ($request, $department, $validated, $ticketSlaService) {
            $ticket = Ticket::create([
                // Provisoire et unique : deux creations simultanees ne se heurtent
                // plus sur la contrainte d'unicite du numero.
                'number' => 'tmp-'.Str::uuid(),
                'department_id' => $department->id,
                'requester_id' => $request->user()->id,
                'subject' => $validated['subject'],
                'description' => $validated['description'] ?? '',
                'category' => $validated['category'],
                'priority' => $validated['priority'],
                'status' => TicketStatus::New,
            ]);

            $ticket->update(['number' => 'IT-'.str_pad((string) $ticket->id, 6, '0', STR_PAD_LEFT)]);
            $ticketSlaService->setDeadlines($ticket);

            TicketActivity::create([
                'ticket_id' => $ticket->id,
                'user_id' => $request->user()->id,
                'event' => 'created',
            ]);

            return $ticket;
        });

        $this->saveAttachments($request, $ticket);

        if (TicketAiTriage::enabled()) {
            SuggestTicketTriage::dispatch($ticket->id);
        }

        $recipients = $this->itAgents($department)->reject(
            fn (User $agent) => $agent->is($request->user())
        );
        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new TicketNotification(
                $ticket,
                'Nouveau ticket à traiter',
                'Un nouveau ticket a été soumis au support informatique.'
            ));
        }

        return redirect()
            ->route('intranet.tickets.show', $ticket)
            ->with('success', 'Votre ticket a été créé.');
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $this->authorizeView($request->user(), $ticket);

        $ticket->load([
            'requester',
            'assignee',
            'comments.user',
            'comments.attachments',
            'attachments' => fn ($query) => $query->whereNull('ticket_comment_id'),
            'activities.user',
        ]);

        $department = $this->itDepartment();
        $user = $request->user();
        $assignable = $this->assignableAgents($user, $ticket, $department);

        return view('intranet.tickets.show', [
            'ticket' => $ticket,
            'isAgent' => $user->canHandleIn($department->id),
            'canAssign' => $assignable !== null,
            'canTake' => $this->canTake($user, $ticket),
            'canDelete' => $this->canDelete($user, $ticket),
            'statuses' => TicketStatus::options(),
            'priorities' => TicketPriority::options(),
            'aiEnabled' => TicketAiTriage::enabled(),
            // Le technicien affecte reste dans la liste meme desactive, sinon
            // enregistrer le formulaire retirerait l'affectation sans le dire.
            'agents' => ($assignable ?? collect())
                ->when($ticket->assignee, fn (Collection $agents) => $agents->push($ticket->assignee))
                ->unique('id')
                ->sortBy('name')
                ->values(),
        ]);
    }

    public function update(Request $request, Ticket $ticket, TicketSlaService $ticketSlaService): RedirectResponse
    {
        $this->authorizeAgent($request->user(), $ticket);
        $department = $this->itDepartment();
        $assignable = $this->assignableAgents($request->user(), $ticket, $department);
        $canAssign = $assignable !== null;

        $rules = [
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
        ];

        if ($canAssign) {
            $rules['assignee_id'] = [
                'present',
                'nullable',
                'integer',
                // Le technicien deja affecte reste acceptable meme s'il a ete
                // desactive, sinon plus personne ne peut enregistrer le ticket.
                Rule::in([...$assignable->modelKeys(), $ticket->assignee_id]),
            ];
        }

        $validated = $request->validate($rules);

        $before = [
            'status' => $ticket->status->value,
            'priority' => $ticket->priority->value,
            'assignee_id' => $ticket->assignee_id,
        ];
        $status = TicketStatus::from($validated['status']);
        $priorityChanged = $before['priority'] !== $validated['priority'];
        $reopened = in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true)
            && ! in_array($status, [TicketStatus::Resolved, TicketStatus::Closed], true);

        // Un ticket fermé reste un ticket résolu : on garde (ou on fixe) sa date
        // de résolution, sans quoi le délai et le SLA de résolution sont perdus.
        $done = in_array($status, [TicketStatus::Resolved, TicketStatus::Closed], true);

        $ticket->update([
            'status' => $status,
            'priority' => $validated['priority'],
            'assignee_id' => $canAssign ? $validated['assignee_id'] : $ticket->assignee_id,
            'resolved_at' => $done ? ($ticket->resolved_at ?? now()) : null,
            'closed_at' => $status === TicketStatus::Closed ? ($ticket->closed_at ?? now()) : null,
        ]);
        $ticket->unsetRelation('assignee');

        if ($priorityChanged) {
            $ticketSlaService->setDeadlines($ticket, resetAlerts: true);
        } elseif ($reopened) {
            $ticketSlaService->restartResolutionDeadline($ticket);
        }

        $after = [
            'status' => $ticket->status->value,
            'priority' => $ticket->priority->value,
            'assignee_id' => $ticket->assignee_id,
        ];
        $changes = array_filter(
            ['status' => ['from' => $before['status'], 'to' => $after['status']],
                'priority' => ['from' => $before['priority'], 'to' => $after['priority']],
                'assignee_id' => ['from' => $before['assignee_id'], 'to' => $after['assignee_id']]],
            fn (array $change, string $key) => $change['from'] !== $change['to'],
            ARRAY_FILTER_USE_BOTH
        );

        if ($changes !== []) {
            TicketActivity::create([
                'ticket_id' => $ticket->id,
                'user_id' => $request->user()->id,
                'event' => 'updated',
                'changes' => $changes,
            ]);

            $requester = $ticket->requester;
            if ($requester && $requester->actif && ! $requester->is($request->user())) {
                $requester->notify(new TicketNotification(
                    $ticket,
                    'Mise à jour de votre ticket',
                    'Votre ticket a été mis à jour par l’équipe informatique.'
                ));
            }

            if ($ticket->assignee && $ticket->assignee->actif
                && $ticket->assignee->id !== $request->user()->id
                && $ticket->assignee_id !== $before['assignee_id']) {
                $ticket->assignee->notify(new TicketNotification(
                    $ticket,
                    'Ticket qui vous est attribué',
                    'Un ticket du support informatique vous a été attribué.'
                ));
            }
        }

        return redirect()
            ->route('intranet.tickets.show', $ticket)
            ->with('success', 'Le ticket a été mis à jour.');
    }

    public function take(Request $request, Ticket $ticket, TicketSlaService $ticketSlaService): RedirectResponse
    {
        $this->authorizeAgent($request->user(), $ticket);
        abort_unless($this->canTake($request->user(), $ticket), 403);
        abort_unless($ticket->status !== TicketStatus::Closed, 422, 'Un ticket fermé ne peut plus être pris en charge.');

        if ($ticket->assignee_id === $request->user()->id && $ticket->status === TicketStatus::InProgress) {
            return redirect()
                ->route('intranet.tickets.show', $ticket)
                ->with('success', 'Vous avez déjà pris ce ticket en charge.');
        }

        $before = [
            'status' => $ticket->status->value,
            'assignee_id' => $ticket->assignee_id,
        ];

        $reopened = $ticket->status === TicketStatus::Resolved;

        $ticket->update([
            'assignee_id' => $request->user()->id,
            'status' => TicketStatus::InProgress,
            'resolved_at' => null,
            'closed_at' => null,
        ]);

        if ($reopened) {
            $ticketSlaService->restartResolutionDeadline($ticket);
        }

        TicketActivity::create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'event' => 'taken',
            'changes' => [
                'status' => ['from' => $before['status'], 'to' => TicketStatus::InProgress->value],
                'assignee_id' => ['from' => $before['assignee_id'], 'to' => $request->user()->id],
            ],
        ]);

        $requester = $ticket->requester;
        if ($requester && $requester->actif && ! $requester->is($request->user())) {
            $requester->notify(new TicketNotification(
                $ticket,
                'Votre ticket est pris en charge',
                'Le responsable IT a pris en charge votre ticket.'
            ));
        }

        return redirect()
            ->route('intranet.tickets.show', $ticket)
            ->with('success', 'Vous avez pris le ticket en charge.');
    }

    public function comment(Request $request, Ticket $ticket): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeView($user, $ticket);
        abort_unless($ticket->status !== TicketStatus::Closed, 422, 'Un ticket fermé ne peut plus recevoir de commentaire.');
        $department = $this->itDepartment();
        $isAgent = $user->canHandleIn($department->id);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'is_internal' => ['sometimes', 'boolean'],
            'attachments' => ['sometimes', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:20480', 'mimes:pdf,png,jpg,jpeg,txt,doc,docx,xls,xlsx'],
        ]);

        $internal = $isAgent && $request->boolean('is_internal');
        $comment = $ticket->comments()->create([
            'user_id' => $user->id,
            'body' => $validated['body'],
            'is_internal' => $internal,
        ]);
        $this->saveAttachments($request, $ticket, $comment);

        if ($isAgent && ! $internal && ! $ticket->first_responded_at) {
            $ticket->update(['first_responded_at' => now()]);
        }

        $recipients = collect();
        if ($ticket->requester && ! $ticket->requester->is($user) && ! $internal && $ticket->requester->actif) {
            $recipients->push($ticket->requester);
        }

        if ($isAgent) {
            if ($ticket->assignee && ! $ticket->assignee->is($user) && $ticket->assignee->actif) {
                $recipients->push($ticket->assignee);
            }
        } else {
            $recipients = $recipients->merge(
                $ticket->assignee ? collect([$ticket->assignee]) : $this->itAgents($department)
            );
        }

        $recipients = $recipients
            ->filter(fn (User $recipient) => $recipient->actif && ! $recipient->is($user))
            ->unique('id');

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new TicketNotification(
                $ticket,
                $internal ? 'Nouvelle note interne' : 'Nouveau commentaire sur un ticket',
                $internal ? 'Une note interne a été ajoutée au ticket.' : 'Un nouveau commentaire a été ajouté au ticket.'
            ));
        }

        return redirect()
            ->route('intranet.tickets.show', $ticket)
            ->with('success', 'Votre commentaire a été ajouté.');
    }

    public function download(Request $request, TicketAttachment $attachment)
    {
        $this->authorizeView($request->user(), $attachment->ticket);

        if ($attachment->comment?->is_internal) {
            $this->authorizeAgent($request->user(), $attachment->ticket);
        }

        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }

    public function destroy(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless($this->canDelete($request->user(), $ticket), 403);

        $number = $ticket->number;
        $ticket->delete();
        Storage::disk('local')->deleteDirectory('tickets/'.$ticket->id);

        return redirect()->route('intranet.tickets.index')->with('success', "Le ticket {$number} a été supprimé.");
    }

    /** Suppression réservée au responsable du département IT et aux super-administrateurs. */
    private function canDelete(User $user, Ticket $ticket): bool
    {
        return $user->is_super_admin
            || ($ticket->department_id === $this->itDepartment()->id && $user->canManageDepartment($ticket->department_id));
    }

    private function itDepartment(): Department
    {
        return Department::query()->where('code', 'IT')->where('is_active', true)->firstOrFail();
    }

    /** @return Collection<int, User> */
    private function itAgents(Department $department): Collection
    {
        return User::query()
            ->where('actif', true)
            ->handlersOf($department->id)
            ->get();
    }

    /**
     * Agents à qui cet utilisateur peut affecter ce ticket, ou null s'il ne peut
     * pas en changer l'affectation : un technicien ne retire pas un ticket à un
     * collègue de même niveau ou de niveau supérieur.
     *
     * @return Collection<int, User>|null
     */
    private function assignableAgents(User $user, Ticket $ticket, Department $department): ?Collection
    {
        if (! $user->canValidateIn($department->id)) {
            $level = $user->effectiveTechLevel($department->id) ?? 0;
            $assignee = $ticket->assignee;

            if ($level <= User::LOWEST_TECH_LEVEL
                || ($assignee && ! $assignee->is($user) && ! $user->canAssignTo($assignee, $department->id))) {
                return null;
            }
        }

        return $this->itAgents($department)
            ->filter(fn (User $agent) => $user->canAssignTo($agent, $department->id))
            ->values();
    }

    /**
     * Tout agent peut prendre un ticket libre ; un technicien ne le retire pas
     * à un collègue de même niveau ou de niveau supérieur.
     */
    private function canTake(User $user, Ticket $ticket): bool
    {
        if (! $user->canHandleIn($ticket->department_id)) {
            return false;
        }

        $assignee = $ticket->assignee;

        return ! $assignee || $assignee->is($user) || $user->canAssignTo($assignee, $ticket->department_id);
    }

    private function authorizeView(User $user, Ticket $ticket): void
    {
        abort_unless(
            $user->is_super_admin
                || $ticket->requester_id === $user->id
                || ($ticket->department_id === $this->itDepartment()->id && $user->canHandleIn($ticket->department_id)),
            403
        );
    }

    private function authorizeAgent(User $user, Ticket $ticket): void
    {
        abort_unless(
            $user->is_super_admin
                || ($ticket->department_id === $this->itDepartment()->id && $user->canHandleIn($ticket->department_id)),
            403
        );
    }

    private function saveAttachments(Request $request, Ticket $ticket, ?TicketComment $comment = null): void
    {
        foreach ($request->file('attachments', []) as $file) {
            $path = $file->store('tickets/'.$ticket->id, 'local');
            $ticket->attachments()->create([
                'ticket_comment_id' => $comment?->id,
                'user_id' => $request->user()->id,
                'disk' => 'local',
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize(),
            ]);
        }
    }
}
