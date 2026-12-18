<?php

namespace App\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Yapay zekâ sağlayıcısı (karar #114). Konuşma sağlayıcıdan bağımsız biçimde saklanır:
 *   ['role' => 'user', 'text' => …]
 *   ['role' => 'assistant', 'text' => …, 'calls' => [[id, name, args]], 'raw' => …, 'provider' => …]
 *   ['role' => 'tool', 'results' => [[id, name, content, error]]]
 * Her adaptör bunu kendi API biçimine çevirir.
 */
abstract class Provider
{
    public const LIST = [
        'anthropic' => ['Anthropic (Claude)', 'https://console.anthropic.com/settings/keys'],
        'gemini' => ['Google Gemini', 'https://aistudio.google.com/apikey'],
        'openai' => ['OpenAI', 'https://platform.openai.com/api-keys'],
    ];

    /** Geçici hatada bekleme süreleri (sn). Yedek model tanımlıyken kısa tutulur: uzun beklemek yerine yedeğe geçilir. */
    public array $waits = [2, 5];

    public function __construct(protected string $key, protected string $model = '', protected string $baseUrl = '') {}

    public static function make(string $provider, string $key, string $model = '', string $baseUrl = ''): self
    {
        return match ($provider) {
            'anthropic' => new AnthropicProvider($key, $model, $baseUrl),
            'gemini' => new GeminiProvider($key, $model, $baseUrl),
            'openai' => new OpenAiProvider($key, $model, $baseUrl),
            default => throw new AiException(__('Bilinmeyen sağlayıcı.')),
        };
    }

    /** @param array<int, array{name: string, description: string, schema: array}> $tools */
    abstract public function chat(string $system, array $messages, array $tools): Reply;

    /** @return array<int, array{id: string, name: string}> */
    abstract public function models(): array;

    abstract protected function defaultBase(): string;

    /** Geliştirme/test: NP_AI_MOCK_URL tüm sağlayıcıları sahte sunucuya yönlendirir (üretimde tanımlı değil) */
    protected function base(): string
    {
        $mock = (string) config('ai.mock_url', '');
        if ($mock !== '') {
            return rtrim($mock, '/').'/'.strtolower(str_replace(['App\\Ai\\', 'Provider'], '', static::class));
        }

        return rtrim($this->baseUrl !== '' ? $this->baseUrl : $this->defaultBase(), '/');
    }

    protected function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::timeout(100)->connectTimeout(10)->acceptJson()->asJson()
            ->withUserAgent('NonePanel/'.config('app.version', 'dev'));
    }

    protected function send(callable $fn): array
    {
        // geçici hatalarda (bağlantı, 429, 5xx) artan beklemeyle iki kez daha denenir; sağlayıcı Retry-After
        // gönderirse (en fazla 10 sn) ona uyulur. Yine olmazsa hata "geçici" işaretlenir: yedek model devreye girer.
        $waits = $this->waits;
        for ($try = 0; ; $try++) {
            try {
                /** @var Response $r */
                $r = $fn();
            } catch (ConnectionException $e) {
                if ($try < count($waits)) {
                    sleep($waits[$try]);

                    continue;
                }
                throw new AiException(__('Yapay zekâ sağlayıcısına bağlanılamadı (ağ ya da zaman aşımı).'), true, $e);
            }
            if ($try < count($waits) && ($r->status() === 429 || $r->status() >= 500)) {
                $ra = (int) $r->header('Retry-After');
                sleep($ra > 0 && $ra <= 10 ? $ra : $waits[$try]);

                continue;
            }
            break;
        }
        $body = $r->json();
        if ($r->successful() && is_array($body)) {
            return $body;
        }
        $msg = is_array($body) ? (string) ($body['error']['message'] ?? $body['message'] ?? '') : '';
        $msg = mb_substr(trim($msg), 0, 300);
        $transient = $r->status() === 429 || $r->status() >= 500;
        throw new AiException(match (true) {
            in_array($r->status(), [401, 403], true) => __('Anahtar geçersiz ya da bu işleme yetkisi yok.').($msg ? ' ('.$msg.')' : ''),
            $r->status() === 404 => __('Model bulunamadı; ayarlardan başka bir model seç.').($msg ? ' ('.$msg.')' : ''),
            $r->status() === 429 => __('Sağlayıcının kullanım sınırına ulaşıldı (kota ya da dakika sınırı). Biraz sonra tekrar dene.'),
            $r->status() >= 500 => __('Seçili model şu an aşırı yoğun ya da yanıt vermiyor (:s). Biraz sonra tekrar dene ya da asistan ayarlarından bir yedek model seç.', ['s' => $r->status()]),
            default => __('Sağlayıcı isteği reddetti (:s).', ['s' => $r->status()]).($msg ? ' '.$msg : ''),
        }, $transient);
    }

    /** araç sonucu metni: tüm sağlayıcılarda düz metin (JSON) */
    protected static function obj(array $a): array|object
    {
        return $a === [] ? (object) [] : $a;
    }
}
