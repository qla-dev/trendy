<?php

namespace App\Console\Commands;

use App\Http\Middleware\AppleReviewDatabase;
use App\Models\User;
use Illuminate\Console\Command;
use Throwable;

final class ProvisionAppleReview extends Command
{
    protected $signature = 'enalog:prepare-apple-review';
    protected $description = 'Provision the mobile reviewer once, only with the verified test database';

    public function handle(AppleReviewDatabase $database): int
    {
        $verifier = stream_get_contents(STDIN);
        if (!hash_equals('1496344ac68600cbd114346553254d8a381ae27dae57ce8bf068ae4e7718d84d', hash('sha256', $verifier))
            || password_get_info($verifier)['algoName'] !== 'bcrypt') {
            $this->error('Missing review verifier.');
            return 1;
        }

        try {
            $status = $database->withClone(function () use ($verifier) {
                $user = User::firstOrCreate(['username' => User::APPLE_REVIEW_USERNAME], [
                    'name' => 'Apple Review',
                    'email' => null,
                    'role' => User::ROLE_USER,
                    'password' => $verifier,
                ]);
                if (!hash_equals($verifier, (string) $user->password) || $user->role !== User::ROLE_USER) {
                    $this->error('Review account already exists. No changes made.');
                    return 1;
                }
                $this->info('Review account verified on test catalog.');
                return 0;
            });
            if (!is_int($status)) {
                $this->error('Review catalog unavailable. Account creation skipped.');
                return 1;
            }
            return $status;
        } catch (Throwable $error) {
            // Never include query bindings in the deploy log.
            $this->error('Review account unavailable. Error '.(int) $error->getCode());
            return 1;
        }
    }
}
