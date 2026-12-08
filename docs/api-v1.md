# API v1

The API is served by the Laravel backend at `/api/v1`. Blade pages remain server-rendered by the same backend. The API does not move database access or business rules into the browser.

## Authentication

The browser uses the existing Entra ID login flow and Laravel session. The API uses Sanctum's stateful SPA authentication on the same origin. Before an unsafe API request, obtain the CSRF cookie from `/sanctum/csrf-cookie`; send the session and XSRF cookies with the request and send the XSRF token in the `X-XSRF-TOKEN` header.

Use `Accept: application/json`. Unauthenticated protected requests return HTTP 401. Authorization failures return HTTP 403. The API does not accept a client-supplied user ID as the authenticated identity.

Set `SANCTUM_STATEFUL_DOMAINS` to the browser host, including a port in local development. Do not enable credentialed wildcard CORS. Same-origin requests do not need CORS.

## Endpoints

| Method | Path | Access | Purpose |
| --- | --- | --- | --- |
| GET | `/api/v1/user` | Authenticated | Current user and application permissions |
| GET | `/api/v1/faqs` | Public | FAQ list |
| POST | `/api/v1/faqs` | Admin | Create FAQ |
| PUT | `/api/v1/faqs/{faq}` | Admin | Update FAQ |
| DELETE | `/api/v1/faqs/{faq}` | Admin | Delete FAQ |
| GET | `/api/v1/mensae?page=0` | Public | Two-week dinner listing |
| GET | `/api/v1/mensae/{mensa}` | Authenticated, authorized cook/operator/admin | Dinner details |
| GET | `/api/v1/mensae/{mensa}/registrations` | Authenticated, authorized cook/operator/admin | Dinner registrations |
| PATCH | `/api/v1/mensae/{mensa}/registrations/{registration}/payment` | Operator/admin | Toggle payment status |

## Response rules

Successful resource responses use a `data` property. Collection responses also include pagination context in `meta` where applicable. Validation errors use Laravel's standard JSON validation response. Resource serializers explicitly select fields; database models are not returned wholesale.

## Migration status

This is the first API slice. Existing Blade routes and forms remain operational. The API currently covers current-user context, FAQ management, dinner listing/details, registration listing, and payment toggling. Registration creation/edit/cancellation, dinner administration, settings, and confirmation workflows still require API endpoints before the frontend can stop using the corresponding web routes.
