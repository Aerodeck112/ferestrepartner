<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Creates (or promotes) a super-admin. The password is asked interactively and never stored in code or history. */
class CreateAdmin extends Command
{
    protected $signature = 'fp:create-admin {email} {--name=Administrator}';

    protected $description = 'Create a super-admin account (password asked interactively)';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $password = (string) $this->secret('Parola (minimum 12 caractere, litere mari și mici, cifre)');
        $v = Validator::make(['email' => $email, 'password' => $password], [
            'email' => ['required', 'email'],
            'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }
        $user = User::firstOrNew(['email' => $email]);
        $user->forceFill(['name' => $user->name ?: $this->option('name'), 'password' => $password, 'is_active' => true, 'email_verified_at' => now()])->save();
        $user->syncRoles(['super-admin']);
        $this->info("Super-admin pregătit: {$email}. La prima autentificare se configurează autentificarea în doi pași.");

        return self::SUCCESS;
    }
}
