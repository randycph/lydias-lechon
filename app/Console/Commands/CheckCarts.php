<?php

namespace App\Console\Commands;

use App\EcommerceModel\Cart;
use App\Mail\CartReminderMail;
use App\Services\AuditTrail;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class CheckCarts extends Command
{
    protected $signature = 'cart:check';
    protected $description = 'Check carts for reminder and cleanup';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $now = Carbon::now();

        $carts = Cart::with('user', 'product')->get();

        $cartsByUser = $carts->groupBy('user_id');

        foreach ($cartsByUser as $userId => $userCarts) {
            $user = $userCarts->first()->user;
    
            if (!$user || !$user->email) {
                continue;
            }
    
            // Find the oldest cart item to calculate how old their cart is
            $oldestCart = $userCarts->sortBy('created_at')->first();
            $created = Carbon::parse($oldestCart->created_at);
            $diffInDays = $created->diffInDays($now);
    
            if ($diffInDays >= 2) {
                // Send reminder email with all their cart items
                try {
                    Mail::to($user->email)->send(new CartReminderMail($userCarts));
                } catch (\Throwable $exception) {
                    app(AuditTrail::class)->record(
                        'cart_reminder_failed',
                        'system failed to submit an abandoned cart reminder for user #' . $userId,
                        [
                            'subject_type' => get_class($user),
                            'subject_id' => (string) $userId,
                            'reference' => (string) $userId,
                            'new_values' => json_encode([
                                'error_type' => get_class($exception),
                            ], JSON_INVALID_UTF8_SUBSTITUTE),
                        ]
                    );

                    throw $exception;
                }

                app(AuditTrail::class)->record(
                    'cart_reminder_submitted',
                    'system submitted an abandoned cart reminder for user #' . $userId,
                    [
                        'subject_type' => get_class($user),
                        'subject_id' => (string) $userId,
                        'reference' => (string) $userId,
                        'new_values' => json_encode([
                            'cart_item_count' => $userCarts->count(),
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );

                $this->info('Reminder sent to ' . $user->email);
            } 
            
            if ($diffInDays >= 5) {
                // Delete all their cart items
                foreach ($userCarts as $cart) {
                    $cart->delete();
                }

                app(AuditTrail::class)->record(
                    'abandoned_cart_cleaned',
                    'system deleted abandoned cart items for user #' . $userId,
                    [
                        'subject_type' => get_class($user),
                        'subject_id' => (string) $userId,
                        'reference' => (string) $userId,
                        'old_values' => json_encode([
                            'cart_item_count' => $userCarts->count(),
                            'cart_ids' => $userCarts->modelKeys(),
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                        'new_values' => json_encode([
                            'cart_item_count' => 0,
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );

                $this->info('Deleted carts for user ID ' . $userId);
            }
        }
    }

    // public function handle()
    // {
    //     $now = Carbon::now();

    //     $carts = Cart::with('user', 'product')->get();

    //     $cartsByUser = $carts->groupBy('user_id');

    //     foreach ($cartsByUser as $userId => $userCarts) {
    //         $user = $userCarts->first()->user;
    
    //         if (!$user || !$user->email) {
    //             continue;
    //         }
    
    //         // Find the oldest cart item to calculate how old their cart is
    //         $oldestCart = $userCarts->sortBy('created_at')->first();
    //         $created = Carbon::parse($oldestCart->created_at);
    //         $diffInHours = $created->diffInHours($now);

    //         if ($diffInHours >= 1) {
    //             Mail::to($user->email)->send(new CartReminderMail($userCarts));
    //             $this->info('Reminder sent to ' . $user->email);
    //         }

    //         if ($diffInHours >= 120) {
    //             foreach ($userCarts as $cart) {
    //                 $cart->delete();
    //             }
    //             $this->info('Deleted carts for user ID ' . $userId);
    //         }
    //     }
    // }
}
