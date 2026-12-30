Stack: Laravel REST API in /backend, React + Vite in /frontend, PostgreSQL.

Rules:
- Keep controllers simple. Logic goes in app/Services/.
- Create a dedicated Form Request class and return Eloquent models wraped in API Resource.
- The frontend has no hardcoded content. Everything comes from the API.
- Write feature tests for every endpoint.
- Never commit secrets.
- Before coding, explain your plan. After coding, explain what changed and why.
- Ask me when a requirement is unclear.