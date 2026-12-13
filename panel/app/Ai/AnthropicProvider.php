<?php

namespace App\Ai;

class AnthropicProvider extends Provider
{
    protected function defaultBase(): string
    {
        return 'https://api.anthropic.com';
    }

    protected function headers(): array
    {
        return ['x-api-key' => $this->key, 'anthropic-version' => '2023-06-01'];
    }

    public function models(): array
    {
        $b = $this->send(fn () => $this->http()->withHeaders($this->headers())->get($this->base().'/v1/models', ['limit' => 100]));

        return collect($b['data'] ?? [])->map(fn ($m) => ['id' => (string) $m['id'], 'name' => (string) ($m['display_name'] ?? $m['id'])])->values()->all();
    }

    public function chat(string $system, array $messages, array $tools): Reply
    {
        $msgs = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') {
                $msgs[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => $m['text']]]];
            } elseif ($m['role'] === 'assistant') {
                $c = [];
                if (($m['text'] ?? '') !== '') {
                    $c[] = ['type' => 'text', 'text' => $m['text']];
                }
                foreach ($m['calls'] ?? [] as $call) {
                    $c[] = ['type' => 'tool_use', 'id' => $call['id'], 'name' => $call['name'], 'input' => self::obj($call['args'])];
                }
                if ($c) {
                    $msgs[] = ['role' => 'assistant', 'content' => $c];
                }
            } elseif ($m['role'] === 'tool') {
                $msgs[] = ['role' => 'user', 'content' => array_map(fn ($r) => ['type' => 'tool_result', 'tool_use_id' => $r['id'],
                    'content' => $r['content'], 'is_error' => (bool) ($r['error'] ?? false)], $m['results'])];
            }
        }
        // ardışık aynı roller birleştirilir (API dönüşümlü rol ister)
        $merged = [];
        foreach ($msgs as $m) {
            if ($merged && end($merged)['role'] === $m['role']) {
                $merged[array_key_last($merged)]['content'] = array_merge(end($merged)['content'], $m['content']);
            } else {
                $merged[] = $m;
            }
        }
        $body = ['model' => $this->model, 'max_tokens' => 4096, 'system' => $system, 'messages' => $merged];
        if ($tools) {
            $body['tools'] = array_map(fn ($t) => ['name' => $t['name'], 'description' => $t['description'], 'input_schema' => $t['schema']], $tools);
        }
        $b = $this->send(fn () => $this->http()->withHeaders($this->headers())->post($this->base().'/v1/messages', $body));
        $text = '';
        $calls = [];
        foreach ($b['content'] ?? [] as $c) {
            if (($c['type'] ?? '') === 'text') {
                $text .= $c['text'];
            } elseif (($c['type'] ?? '') === 'tool_use') {
                $calls[] = ['id' => (string) $c['id'], 'name' => (string) $c['name'], 'args' => (array) ($c['input'] ?? [])];
            }
        }

        return new Reply(trim($text), $calls, null, (int) ($b['usage']['input_tokens'] ?? 0), (int) ($b['usage']['output_tokens'] ?? 0));
    }
}
