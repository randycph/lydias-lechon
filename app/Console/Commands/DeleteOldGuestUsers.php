<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\EcommerceModel\SalesHeader;
use App\Services\AuditTrail;
use Carbon\Carbon;

class DeleteOldGuestUsers extends Command
{
    protected $signature = 'users:delete-old-guests';
    protected $description = 'Delete guest users older than 6 days without successful orders';

    public function handle()
    {
        $startDate = Carbon::create(2026, 4, 4);
        $today = Carbon::now();

        if ($today->lt($startDate)) {
            $this->info('Guest cleanup not started yet.');
            return;
        }

        $cutoff = Carbon::now()->subDays(40);

        $guests = User::where('registration_type', 'guest')
            ->where('created_at', '>=', $startDate)
            ->where('created_at', '<=', $cutoff)
            ->get();

        $deleted = 0;

        foreach ($guests as $guest) {

            $hasSuccessfulOrder = SalesHeader::where('user_id', $guest->id)
                ->where('payment_status', 'PAID')
                ->exists();

            if ($hasSuccessfulOrder) {
                continue;
            }

            // If no successful order OR only abandoned/cancelled orders
            if ($guest->delete()) {
                app(AuditTrail::class)->record(
                    'guest_account_cleaned',
                    'system deleted expired guest account #' . $guest->id,
                    [
                        'subject_type' => User::class,
                        'subject_id' => (string) $guest->id,
                        'reference' => (string) $guest->id,
                        'old_values' => json_encode([
                            'registration_type' => $guest->registration_type,
                            'created_at' => optional($guest->created_at)->toDateTimeString(),
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                        'new_values' => json_encode([
                            'deleted' => true,
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );

                $deleted++;
            }
        }

        logger()->info("Deleted {$deleted} old guest users without successful orders.");

        $this->info("Deleted {$deleted} guest users.");
    }
}
