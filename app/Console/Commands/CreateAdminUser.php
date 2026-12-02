<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Membuat akun admin baru, atau mengganti nama & password admin yang emailnya sudah ada.
 */
#[Signature('admin:buat {email? : Email untuk login admin}')]
#[Description('Buat akun admin panel (atau reset password admin yang sudah ada)')]
class CreateAdminUser extends Command
{
    public const MIN_PASSWORD_LENGTH = 10;

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) ($this->argument('email') ?? $this->ask('Email admin'))));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->components->error('Email tidak valid.');

            return self::FAILURE;
        }

        $existingAdmin = User::query()->where('email', $email)->first();

        $name = trim((string) $this->ask('Nama tampilan', $existingAdmin?->name ?? 'Admin'));
        $password = (string) $this->secret('Password (minimal '.self::MIN_PASSWORD_LENGTH.' karakter)');

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->components->error('Password minimal '.self::MIN_PASSWORD_LENGTH.' karakter.');

            return self::FAILURE;
        }

        if ($password !== (string) $this->secret('Ulangi password')) {
            $this->components->error('Password tidak sama.');

            return self::FAILURE;
        }

        User::query()->updateOrCreate(
            ['email' => $email],
            ['name' => $name === '' ? 'Admin' : $name, 'password' => $password],
        );

        $this->components->info($existingAdmin
            ? "Password admin {$email} sudah diganti."
            : "Admin {$email} berhasil dibuat. Login di /dapur-belakang/login.");

        return self::SUCCESS;
    }
}
