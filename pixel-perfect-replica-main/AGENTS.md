<!-- LOVABLE:BEGIN -->
> [!IMPORTANT]
> This project is connected to [Lovable](https://lovable.dev). Avoid rewriting
> published git history — force pushing, or rebasing/amending/squashing commits
> that are already pushed — as it rewrites history on Lovable's side and the
> user will likely lose their project history.
>
> Commits you push to the connected branch sync back to Lovable and show up in
> the editor, so keep the branch in a working state.

## What Lovable manages

Rules outside this block are the project's own. Change the pieces below in
Lovable, not by hand. With the [Lovable MCP](https://mcp.lovable.dev)
connected, `send_message` asks Lovable to do it; otherwise ask the user to
use the editor.

- **Database.** Do not add or edit `supabase/migrations/` or `drizzle/`.
  Ask Lovable to change the schema.
- **Generated files.** Do not edit a file whose header says it is automatically
  generated.
- **AI gateway.** Keep model calls on Lovable's gateway, and keep
  `LOVABLE_API_KEY` out of browser code.
- **Connectors.** Lovable provides native connectors. `list_connectors` shows
  which are enabled; `add_connector` only returns the dashboard link. When a
  connector is enabled, calls go through the connector gateway and need
  `LOVABLE_API_KEY`. When Lovable does not provide one, users can bring their
  own key and store it in Secrets.
- **Secrets.** Lovable manages them. Do not put secret values in the repo.
<!-- LOVABLE:END -->

## Frontend architecture
- Keep TanStack Start file-based navigation in `src/routes`; preserve the platform router instead of installing React Router so preview and published routing remain compatible.
- Keep PHP REST requests and configurable endpoint paths in `src/services`, and API contracts in `src/types`; no competing server or database is created.
- Fetch the local PHP API only after browser hydration, using React Query; localhost must refer to the user's computer rather than the SSR host.
- Homepage discovery and search stay on the homepage during Phase 1; unavailable later-phase actions disclose their availability without fake navigation or authentication.
- Treat backend success envelopes as authoritative and external application URLs as untrusted; reject failed envelopes and unsafe link protocols.
- Keep statistics fetching and payload validation in `src/services/statistics-api.ts`, using the shared public HTTP transport; absent data must not become fabricated zero counts.
