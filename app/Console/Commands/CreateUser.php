<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateUser extends Command
{
    protected $signature = 'cdn:user {email} {--name=} {--role=admin : viewer, operator or admin}
        {--password= : Asked when left out; or set CDN_ADMIN_PASSWORD}
        {--if-no-users : Do nothing when an account already exists (first start)}';

    protected $description = 'Create a user, or reset the password and role of an existing one';

    public function handle(): int
    {
        if ($this->option('if-no-users') && User::query()->exists()) {
            return self::SUCCESS;
        }
        $password = $this->option('password') ?? env('CDN_ADMIN_PASSWORD') ?? $this->secret('Password');
        $min = (int) config('cdn.password_min');
        $input = ['email' => strtolower($this->argument('email')), 'role' => $this->option('role'), 'password' => (string) $password];
        $validator = Validator::make($input, [
            'email' => 'required|email|max:255',
            'role' => ['required', Rule::in(User::ROLES)],
            'password' => "required|string|min:{$min}",
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $input['email']]);
        $user->fill(['name' => $this->option('name') ?? $user->name ?? $input['email'], 'role' => $input['role'],
            'password' => $input['password'], 'is_active' => true])->save();
        if (! $user->wasRecentlyCreated) {
            $user->endSessions();
        }
        $this->info(($user->wasRecentlyCreated ? 'Created' : 'Updated')." {$user->role} {$user->email}.");

        return self::SUCCESS;
    }
}
