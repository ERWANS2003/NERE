<?php

namespace App\Console\Commands;

use App\Models\MenuCampaign;
use App\Models\User;
use App\Notifications\MenuCampaignNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappelle aux employés désignés qui n'ont pas encore choisi leurs plats :
 * 24 h avant la clôture, ou le vendredi 10 h qui précède la semaine quand
 * aucune date de clôture n'est fixée. Un rappel envoyé dans les 24 h avant
 * ce moment (y compris à la main par le gestionnaire) suffit.
 */
class SendMenuReminders extends Command
{
    protected $signature = 'intranet:rappels-menus';

    protected $description = 'Rappelle aux employés désignés de choisir leurs plats avant la clôture';

    public function handle(): int
    {
        $campaigns = MenuCampaign::query()
            ->openForRegistration()
            ->get()
            ->filter(function (MenuCampaign $campaign): bool {
                $deadline = $campaign->registration_closes_at ?? $campaign->starts_on->copy()->startOfDay();
                $remindAt = $campaign->registration_closes_at?->copy()->subDay()
                    ?? $campaign->starts_on->copy()->subDays(3)->setTime(10, 0);

                return now()->between($remindAt, $deadline)
                    && ($campaign->reminder_sent_at === null || $campaign->reminder_sent_at->lt($remindAt->copy()->subDay()));
            });

        $total = 0;
        foreach ($campaigns as $campaign) {
            $recipients = User::query()
                ->menuChoosers()
                ->whereDoesntHave('menuRegistrations', fn ($query) => $query->where('campaign_id', $campaign->id))
                ->get();

            Notification::send($recipients, new MenuCampaignNotification($campaign, reminder: true));
            $campaign->update(['reminder_sent_at' => now()]);
            $total += $recipients->count();
        }

        $this->info("{$campaigns->count()} semaine(s), {$total} rappel(s) de menu envoyé(s).");

        return self::SUCCESS;
    }
}
