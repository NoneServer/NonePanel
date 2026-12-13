<?php

namespace App\Ai;

use Illuminate\Support\Str;

/** Google Gemini generateContent. Modelin yanıt parçaları (düşünce imzalarıyla) aynen saklanıp geri gönderilir. */
class GeminiProvider extends Provider
{
    protected function defaultBase(): string
    {
        return 'https://generativelanguage.googleapis.com/v1beta';
    }

    public function models(): array
    {
        $b = $this->send(fn () => $this->http()->withHeaders(['x-goog-api-key' => $this->key])->get($this->base().'/models', ['pageSize' => 200]));

        return collect($b['models'] ?? [])->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
            ->map(fn ($m) => ['id' => Str::after((string) $m['name'], 'models/'), 'name' => (string) ($m['displayName'] ?? $m['name'])])
            ->reject(fn ($m) => preg_match('/(embedding|tts|image|audio|robotics|live|veo|imagen|lyria)/i', $m['id']))->values()->all();
    }

    /** Gemini şeması OpenAPI alt kümesi: boş nesne parametresiz bildirilir */
    private static function schema(array $s): ?array
    {
        return empty((array) ($s['properties'] ?? [])) ? null : $s;
    }

    public function chat(string $system, array $messages, array $tools): Reply
    {
        $contents = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') {
                $contents[] = ['role' => 'user', 'parts' => [['text' => $m['text']]]];
            } elseif ($m['role'] === 'assistant') {
                if (($m['provider'] ?? '') === 'gemini' && is_array($m['raw'] ?? null)) {
                    // JSON'dan dizi olarak okunan boş nesneler ({} → []) geri nesne olmalı
                    $parts = array_map(function ($p) {
                        if (isset($p['functionCall'])) {
                            $p['functionCall']['args'] = self::obj((array) ($p['functionCall']['args'] ?? []));
                        }

                        return $p;
                    }, $m['raw']);
                } else {
                    $parts = [];
                    if (($m['text'] ?? '') !== '') {
                        $parts[] = ['text' => $m['text']];
                    }
                    foreach ($m['calls'] ?? [] as $c) {
                        $parts[] = ['functionCall' => ['name' => $c['name'], 'args' => self::obj($c['args'])]];
                    }
                }
                if ($parts) {
                    $contents[] = ['role' => 'model', 'parts' => $parts];
                }
            } elseif ($m['role'] === 'tool') {
                // Gemini 3 çağrıya kimlik verir: yanıtta aynı kimlik dönmeli (kendi ürettiğimiz "g<n>_" kimlikleri gönderilmez)
                $contents[] = ['role' => 'user', 'parts' => array_map(fn ($r) => ['functionResponse' => array_filter(['name' => $r['name'],
                    'id' => preg_match('/^g\d+_/', $r['id']) ? null : $r['id'],
                    'response' => ($r['error'] ?? false) ? ['error' => $r['content']] : ['result' => $r['content']]], fn ($v) => $v !== null)], $m['results'])];
            }
        }
        $body = ['systemInstruction' => ['parts' => [['text' => $system]]], 'contents' => $contents];
        if ($tools) {
            $body['tools'] = [['functionDeclarations' => array_map(function ($t) {
                $d = ['name' => $t['name'], 'description' => $t['description']];
                if ($s = self::schema($t['schema'])) {
                    $d['parameters'] = $s;
                }

                return $d;
            }, $tools)]];
        }
        $model = rawurlencode($this->model);
        $b = $this->send(fn () => $this->http()->withHeaders(['x-goog-api-key' => $this->key])->post($this->base().'/models/'.$model.':generateContent', $body));
        $cand = $b['candidates'][0] ?? null;
        if (! $cand) {
            $why = $b['promptFeedback']['blockReason'] ?? '';
            throw new AiException(__('Model yanıt üretmedi.').($why ? ' ('.$why.')' : ''));
        }
        $parts = $cand['content']['parts'] ?? [];
        $text = '';
        $calls = [];
        foreach ($parts as $i => $p) {
            if (isset($p['text']) && empty($p['thought'])) {
                $text .= $p['text'];
            }
            if (isset($p['functionCall'])) {
                $id = (string) ($p['functionCall']['id'] ?? 'g'.$i.'_'.Str::random(6));
                $calls[] = ['id' => $id, 'name' => (string) $p['functionCall']['name'], 'args' => (array) ($p['functionCall']['args'] ?? [])];
            }
        }

        return new Reply(trim($text), $calls, $parts, (int) ($b['usageMetadata']['promptTokenCount'] ?? 0), (int) ($b['usageMetadata']['candidatesTokenCount'] ?? 0));
    }
}
