# API v1

The API is served by the Laravel backend at `/api/v1`. Blade pages remain server-rendered by the same backend. Database access and business rules remain in Laravel.

## Authentication

The browser uses the existing Entra ID login flow and Laravel session. The API uses Sanctum's stateful SPA authentication on the same origin. Before an unsafe API request, obtain the CSRF cookie from `/sanctum/csrf-cookie`; send the session and XSRF cookies with the request and send the XSRF token in the `X-XSRF-TOKEN` header.

Use `Accept: application/json`. Unauthenticated protected requests return HTTP 401. Authorization failures return HTTP 403. The API does not accept a client-supplied user ID as the authenticated identity.

Set `SANCTUM_STATEFUL_DOMAINS` to the browser host, including a port in local development. Do not enable credentialed wildcard CORS. Same-origin requests do not need CORS.

## Endpoints

| Method | Path | Access | Purpose |
| --- | --- | --- | --- |
| GET | `/api/v1/user` | Authenticated | Current user and application permissions |
| PATCH | `/api/v1/user/settings` | Authenticated | Update personal food preferences |
| GET | `/api/v1/faqs` | Public | FAQ list |
| POST / PUT / DELETE | `/api/v1/faqs` | Admin | FAQ management |
| GET | `/api/v1/mensae?page=0` | Public | Two-week dinner listing |
| GET | `/api/v1/mensae/{mensa}` | Authenticated, authorized cook/operator/admin | Dinner details |
| POST | `/api/v1/mensae` | Admin | Create dinner |
| PUT | `/api/v1/mensae/{mensa}` | Operator/admin | Update dinner; operators can change only dinner price and capacity |
| POST | `/api/v1/mensae/{mensa}/close` | Admin | Close dinner |
| POST | `/api/v1/mensae/{mensa}/reopen` | Admin | Reopen dinner |
| POST | `/api/v1/mensae/{mensa}/cancel` | Operator/admin | Cancel dinner |
| POST | `/api/v1/mensae/{mensa}/print-state` | Admin | Send final dinner state and close dinner |
| GET | `/api/v1/mensae/{mensa}/logs` | Admin | Audit log |
| POST | `/api/v1/mensae/user-search` | Operator/admin | Search assigned Entra users by display name |
| POST | `/api/v1/mensae/{mensa}/registrations/invitations` | Authenticated user | Invite an Entra user by email; email confirmation is required |
| POST | `/api/v1/mensae/{mensa}/registrations/attendees` | Operator/admin | Add an Entra user to a dinner |
| POST | `/api/v1/mensae/{mensa}/registrations/{registration}/introductions` | Operator/admin | Add introductions to an attendee |
| GET | `/api/v1/mensae/{mensa}/registrations` | Authorized cook/operator/admin | Dinner registrations |
| POST | `/api/v1/mensae/{mensa}/registrations` | Authenticated user | Register self and optionally one introduction |
| PATCH / DELETE | `/api/v1/mensae/{mensa}/registrations/{registration}` | Owner/operator/admin | Update or cancel a registration |
| PATCH | `/api/v1/mensae/{mensa}/registrations/{registration}/payment` | Operator/admin | Toggle payment status |
| GET | `/api/v1/registration-links/{code}` | Registration capability link | Read confirmation-link state |
| POST | `/api/v1/registration-links/{code}/confirm` | Registration capability link | Confirm registration |
| POST | `/api/v1/registration-links/{code}/cancel` | Registration capability link | Cancel registration |

## Registration payload

```json
{
  "vegetarian": false,
  "dishwasher": false,
  "allergies": null,
  "extra_info": null,
  "extra_options": [],
  "intro": {
    "vegetarian": false,
    "allergies": null,
    "extra_info": null,
    "extra_options": []
  }
}
```

The `intro` property is optional. Authenticated users can invite another assigned Entra user by email; that registration remains unconfirmed until the recipient uses the confirmation link. Operators can add an attendee as confirmed. Option IDs are checked against the selected dinner. Capacity is checked under a row lock. The API derives the user identity from Sanctum; callers cannot select an arbitrary user.

## Migration status

The API now covers current-user context, personal settings, FAQ management, dinner listing/details and administration, registration listing/create/update/cancel, payment toggling, and confirmation-link actions. Bulk introductions are supported; remaining web-only flows are limited to the old Blade-specific presentation and any unported mail-driven registration editing. Existing Blade routes remain available during this migration.
