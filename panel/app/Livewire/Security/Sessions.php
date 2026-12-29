<?php

namespace App\Livewire\Security;

use App\Models\Account;
use App\Models\Setting;
use App\Models\User;
use App\Support\UserAgent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Panel oturumları ve giriş geçmişi (karar #104): yönetici ve müşteri oturumlarını görme ve kapatma,
 * başarılı/başarısız girişler, yeni cihaz bildirimi ayarı. Oturum kapatma veritabanındaki oturumu siler;
 * yöneticide "beni hatırla" belirteci de yenilenir (hatırlanan cihazlar yeniden giriş ister).
 */
#[Layout('layouts::app')]
class Sessions extends Component
{
    #[Url(as: 'sekme', except: 'yonetici')]
    public string $tab = 'yonetici';

    #[Url(as: 'sonuc', except: '')]
    public string $result = '';

    public bool $notifyCustomer = true;
    public ?array $confirm = null; // ['kind' => root|user|others|user_all, 'id' => .., 'label' => ..]

    public function mount(): void
    {
        $this->notifyCustomer = (bool) Setting::get('notify.customer_login', true);
    }

    private function alive(): int
    {
        return now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp();
    }

    public function updatedNotifyCustomer(): void
    {
        Setting::put('notify.customer_login', $this->notifyCustomer);
        $this->dispatch('toast', type: 'ok', message: __('Ayar kaydedildi.'));
    }

    public function ask(string $kind, string $id = '', string $label = ''): void
    {
        $this->confirm = ['kind' => $kind, 'id' => $id, 'label' => $label];
    }

    public function doConfirm(): void
    {
        $c = $this->confirm;
        $this->confirm = null;
        if (! $c) {
            return;
        }
        $mine = session()->getId();
        $n = 0;
        switch ($c['kind']) {
            case 'root':
                $row = DB::table('sessions')->where('id', $c['id'])->first();
                if ($row && $row->id !== $mine) {
                    $n = DB::table('sessions')->where('id', $row->id)->delete();
                    $this->rotateRemember((int) $row->user_id);
                }
                break;
            case 'others':
                $n = DB::table('sessions')->where('user_id', auth()->id())->where('id', '!=', $mine)->delete();
                $this->rotateRemember((int) auth()->id());
                break;
            // müşteri oturumları belirteçtir (karar #158): belirteç silinince müşteri süreci oturumu tanımaz
            case 'user':
                $n = DB::table('customer_tokens')->where('id', (int) $c['id'])->delete();
                break;
            case 'user_all':
                $n = DB::table('customer_tokens')->delete();
                DB::table('customer_sessions')->whereNotNull('user_id')->delete();
                break;
        }
        $this->dispatch('toast', type: 'ok', message: trans_choice(':n oturum kapatıldı.|:n oturum kapatıldı.', $n, ['n' => $n]));
    }

    /** "beni hatırla" belirteci yenilenir: hatırlanan cihazlar oturum açamaz */
    private function rotateRemember(int $userId): void
    {
        User::whereKey($userId)->first()?->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }

    public function render()
    {
        $mine = session()->getId();
        $data = [];
        if ($this->tab === 'yonetici') {
            $users = User::pluck('email', 'id');
            $data['rows'] = DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', $this->alive())
                ->orderByDesc('last_activity')->limit(200)->get()
                ->map(fn ($s) => ['id' => $s->id, 'who' => $users[$s->user_id] ?? '#'.$s->user_id, 'ip' => $s->ip_address, 'device' => UserAgent::describe($s->user_agent),
                    'ua' => $s->user_agent, 'last' => $s->last_activity, 'current' => $s->id === $mine])->all();
        } elseif ($this->tab === 'musteri') {
            $accs = Account::pluck('domain', 'id');
            $names = Account::pluck('username', 'id');
            $data['rows'] = \App\Services\CustomerTokens::active()->limit(300)->get()
                ->map(fn ($s) => ['id' => (string) $s->id, 'who' => $names[$s->account_id] ?? '#'.$s->account_id, 'domain' => $accs[$s->account_id] ?? '', 'ip' => $s->ip,
                    'device' => UserAgent::describe((string) $s->user_agent), 'ua' => $s->user_agent, 'last' => \Illuminate\Support\Carbon::parse($s->last_used_at)->getTimestamp(),
                    'admin' => (bool) $s->impersonator_id])->all();
        } else {
            $q = DB::table('login_events')->orderByDesc('id')->limit(300);
            if (in_array($this->result, ['ok', 'failed', '2fa_failed'], true)) {
                $q->where('result', $this->result);
            }
            if ($this->result === 'new') {
                $q->where('new_device', true);
            }
            $data['events'] = $q->get()->map(fn ($e) => (array) $e + ['device' => UserAgent::describe($e->user_agent)])->all();
        }

        return view('livewire.security.sessions', $data)->title(__('Panel oturumları'));
    }
}
