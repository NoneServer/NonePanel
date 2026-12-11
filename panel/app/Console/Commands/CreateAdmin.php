<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    protected $signature = 'panel:admin-create';

    protected $description = 'Root panel yöneticisi oluşturur (parola ekranda görünmez)';

    public function handle(): int
    {
        $name = text('Ad soyad', required: true);
        $email = text(__('E-posta (giriş adı)'), required: true, validate: fn ($v) => Validator::make(['e' => $v], ['e' => 'email|unique:users,email'])->errors()->first('e') ?: null);
        $pass = password('Parola (en az 12 karakter)', required: true, validate: fn ($v) => Validator::make(['p' => $v], ['p' => ['required', Password::min(12)->letters()->numbers()]])->errors()->first('p') ?: null);
        $again = password('Parola (tekrar)', required: true);

        if ($pass !== $again) {
            $this->error(__('Parolalar eşleşmiyor.'));

            return self::FAILURE;
        }

        User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($pass)]);
        $this->info(__('Yönetici oluşturuldu. İlk girişte iki adımlı doğrulamayı kurman istenecek.'));

        return self::SUCCESS;
    }
}
