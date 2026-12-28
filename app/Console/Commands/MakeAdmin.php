<?php

namespace App\Console\Commands;

use App\Accounts\People;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class MakeAdmin extends Command
{
    protected $signature = 'bus:make-admin {email}
        {--password= : Skip the prompt, for command runners with no terminal}';

    protected $description = 'Set the login of whoever runs the site, replacing any earlier one';

    public function handle(): int
    {
        $input = [
            'email' => $this->argument('email'),
            'password' => (string) ($this->option('password') ?? $this->secret('Password (min 12 characters)')),
        ];

        $validator = Validator::make($input, [
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:12'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if (! app(People::class)->setOwner($input['email'], Hash::make($input['password']))) {
            $this->error('Someone else on this site signs in with that email.');

            return self::FAILURE;
        }

        $this->info("Admin {$input['email']} is ready.");

        return self::SUCCESS;
    }
}
