# AI Chat Persistence and Error Handling — Design

## Intent

The copilot currently keeps the conversation only in Vue component state. Reloading the page,
navigating away, or a server-side restart loses every message. On top of that, failures are
easy to miss: a failed provider call emits an SSE `error` event that leaves the assistant
bubble empty, and provider error payloads are read from `error.message` even though
Cloudflare and OpenRouter return `errors[0].message` / `error.message` in different shapes.
The user wants conversations that survive a reload, and failures that always show a clear,
non-empty explanation.

## Goals

- Persist each workspace's chat history in the database, scoped to the organization AND the
  signed-in user, so a reload restores the conversation.
- Keep the existing streaming UX: tokens arrive as SSE frames, surfaces render in the last
  assistant turn.
- Add a "New chat" action that clears the current conversation.
- Surface errors at every layer: provider HTTP errors, SSE `error` events, non-OK HTTP
  responses, and empty assistant replies. Never leave a blank assistant bubble without an
  explanation.
- Read provider messages from all observed shapes: `error.message`, `errors[0].message`, and
  OpenRouter/Cloudflare error envelopes.

## Non-goals

- No multi-user shared chat history (history is per user within the workspace).
- No pruning/retention policy beyond a fixed cap of recent messages.
- No changes to the AI provider resolution logic or the tool-calling loop.
- No UI redesign beyond the two additions (restored history + New chat + error banner).

## Constraints

- Laravel 13 / PHP 8.4, PHPUnit, Inertia v2 + Vue 3, Tailwind 4.
- Follow existing conventions: `#[Fillable]` models, `BelongsToOrganization`, factories,
  Feature tests with `RefreshDatabase`, named routes, `php artisan make:*`.
- Cap stored history to the most recent 100 messages per user/org to bound table growth.
- `AiChatRequest` already caps input at 40 messages / 32k chars; keep that contract.
- The existing SSE framing is LF-only (fixed earlier) and must stay LF-only.

## Approaches considered

1. **Server-side DB history (chosen)** — new `ai_chat_messages` table; controller loads history
   for the AI page and appends user/assistant turns after the stream completes. Survives server
   restarts and works on Render's ephemeral filesystem (DB is Supabase). Costs one migration,
   one model, one factory, and a few controller tests.
2. **localStorage in the browser** — trivial to implement, but history is tied to one browser,
   lost on cache clear, and can't be inspected or bounded server-side. Rejected: the app is
   already multi-tenant with a persistent DB, and Render's filesystem lesson argues for
   server-side state.
3. **Session storage** — only lasts until logout/session expiry and would bloat the sessions
   table. Rejected.

## Design

### Persistence

- Migration `create_ai_chat_messages_table`: `id`, `organization_id` (FK, cascade),
  `user_id` (FK, cascade), `role` (`user`|`assistant`), `content` (text), `timestamps`;
  index on `(organization_id, user_id, id)`.
- Model `AiChatMessage` with `#[Fillable(['organization_id','user_id','role','content'])]`,
  `BelongsToOrganization`, and a static `historyFor(int $organizationId, int $userId): \Illuminate\Database\Eloquent\Collection` that returns the latest 100 messages in ascending order.
- Factory `AiChatMessageFactory` with sensible defaults.
- `AiController::index` adds prop `chat_messages` = array of `{role, content}` for the
  current user/org. `Ai/Index.vue` prop `chatMessages` (default `[]`) seeds `messages.value`.
- `AiController::chat` after a successful `run()` appends the user message (last validated
  message) and the final assistant content to storage. A new `ai/chat/clear` POST route
  deletes the current user/org's rows and returns a redirect/JSON.
- Cap enforcement: after appending, delete rows beyond the newest 100 per user/org.

### Error handling

- `AiService::providerMessage()` reads, in order: `error.message`, `errors.0.message`,
  `message`, then status-based fallbacks. This covers CF (`errors[0].message`), OpenRouter
  (`error.message`), and generic OpenAI-compatible providers.
- `AiController::chat` emits `event: error` with the same message on any `AiException`, and
  also when `run()` returns an empty string (no content and no tool result) — message
  "The AI provider returned an empty response. Check the model name and try again."
- `Ai/Index.vue`: `consumeStream` already throws on `event: error`. Add a guard in `send()`:
  if the stream ends and the assistant content is still empty, set a friendly error and remove
  the empty bubble. Add the existing `error` banner (already present) as the single place all
  failures show. Add a "New chat" button in the chat card header that POSTs the clear route,
  resets messages/surfaces, and clears the error.
- Never surface the raw provider token in an error (config token is server-side only).

### What's left to the builder

- Exact copy for the empty-reply and clear-confirmation messages (use the values in this doc).
- Whether to show a timestamp per message (not required; skip).

## Testing

- Feature: history is loaded in `ai.index` and scoped to user + org.
- Feature: `ai.chat` persists user + assistant turns; clear route removes only that user's rows.
- Feature: provider error envelopes (`errors[0].message`, `error.message`) produce the right
  `AiException` message and SSE `error` event.
- Feature: empty provider reply emits an SSE `error` event instead of a blank bubble.
- JS: `parseFrames` already tested; add a test for the empty-reply handling only if pure logic
  is extracted (otherwise covered by feature tests).
