---
title: AI assistant
section: Help
order: 80
routes: u.ai
summary: Ask about your site with your own Claude, Gemini or OpenAI key; changes only with your approval.
---
Ask questions about your site: it looks at logs, settings and status itself and can read this guide. If it suggests a change, it does it **only with your approval**. The assistant can only act on your own account.

## Connecting

The assistant uses the provider you choose (Anthropic Claude, Google Gemini or OpenAI) with **your own API key**; if it costs anything you pay the provider.

1. **Connect key**.
2. Choose a **Provider**; create a key from the "Get a key here" link.
3. Paste the **API key** → **Fetch models** → choose a **Model**. Optionally choose a **Fallback model** too: it is used when the selected model is overloaded (503, quota).
4. **The assistant may suggest changes** (when off it only looks and explains).
5. **Save**.

The key is stored encrypted on the server. With free-tier Gemini keys Google may use what is sent; a key with billing enabled is recommended.

## Using it

- On the **Assistant** page, or in the side panel opened by the button at the bottom right of every page. The side panel knows which page you are on.
- **Enter** sends, **Shift+Enter** for a new line.
- Every action that changes something is shown as a card first: **Confirm** or **Reject**. Delete operations are not available to the assistant.
- Your questions and what the assistant looks at are sent to the provider; secrets such as passwords are masked first.

Chats are kept for 90 days; **Delete chat** removes one. If your package doesn't include the assistant it isn't shown in the menu.
