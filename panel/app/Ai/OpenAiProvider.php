<?php

namespace App\Ai;

/** OpenAI Chat Completions; root panelinde adres değiştirilerek uyumlu sağlayıcılar da (OpenRouter, Ollama…) kullanılabilir */
class OpenAiProvider extends Provider
{
    protected function defaultBase(): string
    {
        return 'https://api.openai.com/v1';
    }

    public function models(): array
    {
        $b = $this->send(fn () => $this->http()->withToken($this->key)->get($this->base().'/models'));
        $skip = '/(embed|tts|whisper|dall-e|image|audio|realtime|moderation|transcri|search|babbage|davinci|sora|speech)/i';

        return collect($b['data'] ?? [])->pluck('id')->map(fn ($i) => (string) $i)->reject(fn ($i) => preg_match($skip, $i))
            ->sort()->values()->map(fn ($i) => ['id' => $i, 'name' => $i])->all();
    }

    public function chat(string $system, array $messages, array $tools): Reply
    {
        $msgs = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') {
                $msgs[] = ['role' => 'user', 'content' => $m['text']];
            } elseif ($m['role'] === 'assistant') {
                $a = ['role' => 'assistant', 'content' => ($m['text'] ?? '') !== '' ? $m['text'] : null];
                if (! empty($m['calls'])) {
                    $a['tool_calls'] = array_map(fn ($c) => ['id' => $c['id'], 'type' => 'function',
                        'function' => ['name' => $c['name'], 'arguments' => json_encode(self::obj($c['args']), JSON_UNESCAPED_UNICODE)]], $m['calls']);
                }
                $msgs[] = $a;
            } elseif ($m['role'] === 'tool') {
                foreach ($m['results'] as $r) {
                    $msgs[] = ['role' => 'tool', 'tool_call_id' => $r['id'], 'content' => $r['content']];
                }
            }
        }
        $body = ['model' => $this->model, 'messages' => $msgs];
        if ($tools) {
            $body['tools'] = array_map(fn ($t) => ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema']]], $tools);
        }
        $b = $this->send(fn () => $this->http()->withToken($this->key)->post($this->base().'/chat/completions', $body));
        $msg = $b['choices'][0]['message'] ?? [];
        $calls = [];
        foreach ($msg['tool_calls'] ?? [] as $c) {
            $args = json_decode((string) ($c['function']['arguments'] ?? '{}'), true);
            $calls[] = ['id' => (string) $c['id'], 'name' => (string) ($c['function']['name'] ?? ''), 'args' => is_array($args) ? $args : []];
        }

        return new Reply(trim((string) ($msg['content'] ?? '')), $calls, null, (int) ($b['usage']['prompt_tokens'] ?? 0), (int) ($b['usage']['completion_tokens'] ?? 0));
    }
}
