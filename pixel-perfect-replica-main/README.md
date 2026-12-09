# CareerBridge — Phase 1

Professional job portal frontend. Phase 1 includes the design system, responsive homepage, keyword/location search, featured opportunities, category discovery, recruitment CTA, and statistics integration preparation with loading, error, and empty states. Live statistics integration is pending a reachable PHP endpoint and confirmation of its response contract. No sample vacancies, fake statistics, fake authentication, backend, or database are provided.

## Build with Lovable

Open your project in the [Lovable editor](https://lovable.dev) and keep building.

- **Ship faster**: describe what you want to build and Lovable handles the code.
- **Stay in sync**: connect the project to GitHub and every change made in Lovable is committed straight to your repository.
- **Full ownership**: this code is yours. Push to your repository and your changes sync back into Lovable, ready for your next prompt.

## Development

Install dependencies with `bun install` and start with `bun run dev` (or use the npm commands below). Copy `.env.example` to `.env` and configure `VITE_API_BASE_URL`. The default is `http://localhost/careerbridge-backend/api/v1`. The framework uses React 19, TypeScript, Tailwind v4, Vite, and TanStack Start's existing router rather than React Router.

### PHP connection

Start Apache and your separately developed PHP backend in XAMPP. Requests use Axios with credentials. The PHP service must allow the frontend's exact origin via CORS, return `Access-Control-Allow-Credentials: true`, and handle preflight requests. HTTPS previews may block an HTTP localhost service; use a local frontend alongside XAMPP or a secure reachable backend for integration testing. The frontend contains no server proxy.

Homepage endpoints are centralized in `src/services/public-api.ts`: `/jobs/featured`, `/jobs`, `/categories`, and `/stats`. Responses must use `{ success, message, data, errors? }`. Job arrays contain `id`, `title`, `company`, `location`, `job_type`, `source` (`Jooble`, `Adzuna`, or `employer`), and optional `salary`, `category`, `external_url`. `/jobs` can return an array or `{ jobs: [] }`. Categories use `id`, `name`, and optional `job_count`. Statistics use `jobs`, `employers`, `job_seekers`, `categories`. Align these contracts with PHP before integration testing.

Statistics fetching and response validation are centralized in `src/services/statistics-api.ts`, reusing the shared public Axios transport for `GET /stats`. Empty `null`, `{}`, or `[]` payloads show an empty state without invented counts. All four statistics fields must be nonnegative safe integers; explicit zero counts are valid. Incomplete or malformed data shows an error rather than silently substituting values. These frontend assumptions still need confirmation against the PHP backend.

If categories are unavailable, the homepage displays generic career fields without invented counts. Statistics show a loading indicator while fetching and dashes when unavailable. Jobs show an honest connection error or empty state. Existing reusable job cards receive typed backend data unchanged. Future account and legal-page links disclose that those pages are not yet available.

### Next phases

Job listings/details, authentication, job seeker tools, employer tools, administrator tools, full API integration, and PHP end-to-end testing remain intentionally unimplemented to respect the requested development order. Before authentication is built, PHP must provide session verification, secure HttpOnly cookies, CSRF protection, and server-side permissions. Never publish without explicit permission.

Run focused tests with `bunx vitest run --maxWorkers=2`. Semantic design tokens live in `src/styles.css`; reusable portal pieces live in `src/components/careerbridge`.

Prefer working locally? You need Node.js and npm — [install with nvm](https://github.com/nvm-sh/nvm#installing-and-updating).

```sh
git clone <this-repository-url>
cd <repository-name>
npm i
npm run dev
```

## Built with

- TanStack Start
- TypeScript
- React
- Tailwind CSS
