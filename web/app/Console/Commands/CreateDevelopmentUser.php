<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Rules\ValidAccountPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

class CreateDevelopmentUser extends Command
{
    protected $signature = 'sbc:dev-user';

    protected $description = 'Create a local-only account with an explicit workspace assignment';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Development accounts may only be created in the local environment.');

            return self::FAILURE;
        }
        $name = text('Name', required: true);
        $email = strtolower(trim(text('Email address', required: true)));
        $role = select('Assigned role', array_column(Role::cases(), 'value'));
        $secret = password('Password (at least 12 characters)', required: true);
        $data = compact('name', 'email');
        $data['password'] = $secret;
        $validator = Validator::make($data, ['name' => 'required|string|max:255', 'email' => 'required|email|max:254|unique:users,email', 'password' => ['required', Password::min(12), new ValidAccountPassword]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        DB::transaction(function () use ($data, $role) {
            $user = User::create($data);
            $user->roleAssignments()->create(['role' => $role]);
        });
        $this->info('Local account created. No production invitation or email was sent.');

        return self::SUCCESS;
    }
}
