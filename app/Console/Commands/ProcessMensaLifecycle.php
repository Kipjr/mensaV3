<?php

namespace App\Console\Commands;

use App\Models\Mensa;
use App\Models\MensaSetting;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ProcessMensaLifecycle extends Command
{
    protected $signature = 'mensa:process-lifecycle';
    protected $description = 'Close expired Mensas, store financial snapshots and hide expired cancellations';

    public function handle(): int
    {
        Mensa::query()
            ->where('closed', false)
            ->where('closing_time', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($mensas): void {
                foreach ($mensas as $mensa) {
                    $mensa->refresh();
                    if ($mensa->closed || $mensa->closing_time->isFuture()) {
                        continue;
                    }

                    $snapshot = [
                        'budget' => (float) $mensa->budget(),
                        'signup_count' => $mensa->users()->count(),
                    ];

                    $mensa->forceFill([
                        'closed' => true,
                        'closed_snapshot_at' => now(),
                        'closed_budget_snapshot' => $snapshot['budget'],
                        'closed_signup_snapshot' => $snapshot['signup_count'],
                    ])->save();

                    Audit::record('mensa.closed.automatically', $mensa, ['closed' => false], $snapshot);

                    $cfo = MensaSetting::value('cfo_email');
                    if (is_string($cfo) && filter_var($cfo, FILTER_VALIDATE_EMAIL)) {
                        $currentBudget = (float) $mensa->fresh()->budget();
                        $body = implode("\n", [
                            'Mensa: ' . $mensa->title,
                            'Date: ' . $mensa->date->toDateTimeString(),
                            'Budget at closing: €' . number_format($snapshot['budget'], 2, '.', ''),
                            'Signups at closing: ' . $snapshot['signup_count'],
                            'Current budget: €' . number_format($currentBudget, 2, '.', ''),
                        ]);
                        Mail::raw($body, function ($message) use ($cfo, $mensa): void {
                            $message->to($cfo)->subject('Mensa financial closing: ' . $mensa->title);
                        });
                    }
                }
            });

        Mensa::query()
            ->where('cancelled', true)
            ->whereNotNull('visible_until')
            ->where('visible_until', '<=', now())
            ->whereNull('archived_at')
            ->chunkById(100, function ($mensas): void {
                foreach ($mensas as $mensa) {
                    $mensa->forceFill(['archived_at' => now()])->save();
                    Audit::record('mensa.archived.automatically', $mensa, ['archived_at' => null], [
                        'archived_at' => $mensa->archived_at?->toISOString(),
                    ]);
                }
            });

        return self::SUCCESS;
    }
}
