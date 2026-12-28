<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    // --name, --email ve --password-stdin birlikte verilirse soru sorulmaz (kurulum betiği bilgileri başta toplar).
    // Parola yalnızca standart girdiden okunur; komut satırında ya da ortam değişkeninde taşınmaz.
    protected $signature = 'panel:admin-create {--name= : Ad soyad} {--email= : E-posta (giriş adı)} {--password-stdin : Parolayı standart girdiden oku}';

    protected $description = 'Root panel yöneticisi oluşturur (parola ekranda görünmez)';

    public function handle(): int
    {
        if ($this->option('password-stdin')) {
            return $this->fromOptions();
        }

        $name = text('Ad soyad', required: true);
        $email = text(__('E-posta (giriş adı)'), required: true, validate: fn ($v) => $this->emailError($v));
        $pass = password('Parola (en az 12 karakter)', required: true, validate: fn ($v) => $this->passError($v, $email));
        $again = password('Parola (tekrar)', required: true);

        if ($pass !== $again) {
            $this->error(__('Parolalar eşleşmiyor.'));

            return self::FAILURE;
        }

        return $this->create($name, $email, $pass);
    }

    private function fromOptions(): int
    {
        $name = trim((string) $this->option('name'));
        $email = trim((string) $this->option('email'));
        $pass = rtrim((string) stream_get_contents(STDIN), "\r\n");
        $err = ($name === '' ? __('Ad soyad boş olamaz.') : null) ?? $this->emailError($email) ?? $this->passError($pass, $email);
        if ($err) {
            $this->error($err);

            return self::FAILURE;
        }

        return $this->create($name, $email, $pass);
    }

    private function emailError(string $v): ?string
    {
        return Validator::make(['e' => $v], ['e' => 'required|email|unique:users,email'], [], ['e' => __('e-posta')])->errors()->first('e') ?: null;
    }

    private function passError(string $v, string $email): ?string
    {
        return Validator::make(['p' => $v], ['p' => \App\Support\PasswordPolicy::rules('admin', [$email])], [], ['p' => __('parola')])->errors()->first('p') ?: null;
    }

    private function create(string $name, string $email, string $pass): int
    {
        User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($pass)]);
        $this->info(__('Yönetici oluşturuldu. İlk girişte iki adımlı doğrulamayı kurman istenecek.'));

        return self::SUCCESS;
    }
}
