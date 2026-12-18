---
title: AI assistant
section: Getting started
order: 13
routes: ai.index
summary: Investigate the server by asking questions, with your own Claude, Gemini or OpenAI key, and approved changes.
---
The assistant answers questions about the server: it looks at logs, services and settings itself. It only makes changes with your approval. It can also read this guide, so you can ask "where is this setting?".

## Connecting

The assistant uses the AI provider you choose (Anthropic Claude, Google Gemini or OpenAI) with **your own API key**; if it costs anything you pay the provider, NonePanel charges nothing.

1. **Connect key** (or **Settings**).
2. Choose a **Provider**. The "Get a key here" link opens the provider's key page.
3. Paste the **API key**, press **Fetch models**, pick a **Model** from the list. **Fallback model (optional)**: used when the selected model is overloaded (503, quota); free models are often overloaded, so a light model is recommended (e.g. Gemini Flash-Lite). The panel preselects one.
4. **API address** (optional, OpenAI only): for another OpenAI-compatible service (e.g. OpenRouter). Empty means OpenAI.
5. **The assistant may suggest changes:** when on it can suggest changes (each shown to you first); when off it only looks and explains.
6. **Save**.

The key is stored encrypted on the server and never sent back to the browser. **Delete key** removes it.

> With free-tier Gemini keys, Google may use what is sent to improve its products. For server information, a key with billing enabled is recommended.

## Privacy and safety

- Your questions and what the assistant looks at (log lines, settings, file contents) are sent to the provider you chose. Secrets such as passwords and keys are **masked** before sending.
- Every action that changes something (restarting a service, getting SSL, removing an IP block…) is first shown to you as a card: **Confirm** or **Reject**. Nothing happens without approval.
- **Delete operations are not available to the assistant at all.**
- Actions taken by the assistant are written to the [Audit log](audit) with a "· AI" suffix.

## Using it

- **Assistant page:** conversations on the left, the chat on the right. **New chat**. Example questions: "How is the server doing overall?", "Any errors in the system logs in the last hour?", "Any site whose certificate expires within 20 days?", "Which IP addresses are blocked right now and why?".
- **On every page:** the assistant button at the bottom right opens it as a side panel. It stays open as you move between pages and knows which page you are on; you can ask "what is this error on this page?".
- Type a message and press **Enter** to send; **Shift+Enter** for a new line. Messages are limited to 8000 characters.
- While the assistant uses a tool, a short note shows what it is doing (e.g. "Reading system logs"). Token usage is shown under each answer.
- While an approval is pending you can't send a new message; approve or reject first.

Chats are kept for 90 days. **Delete chat** removes a chat permanently; actions the assistant took stay in the audit log.

To use the same tools from an AI client outside the panel: [API keys and MCP](api-mcp).
