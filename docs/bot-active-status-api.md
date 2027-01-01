# Bot Active Status — Admin API

Admin dashboard se kisi bot ko **active** ya **inactive** karne ke liye.

Inactive bots bot activity scheduler (`app:execute-bot-activity`) me **select nahi** hote — like/comment nahi karenge.

---

## Auth

1. Admin login: `POST /api/admin/signin`
2. Token header me bhejo:

```http
Authorization: Bearer {admin_token}
Accept: application/json
```

Route `auth:sanctum` + `admin` middleware ke under hai:  
`/api/admin/...`

---

## Update Bot Active Status

### Endpoint

```http
POST /api/admin/bots/{id}/active-status
Content-Type: application/json
Authorization: Bearer {admin_token}
```

### Path params

| Param | Type | Required | Description |
|--------|------|----------|-------------|
| `id` | number | Yes | Bot user id |

### Body

| Field | Type | Required | Accepted values | Description |
|--------|------|----------|-----------------|-------------|
| `is_active` | boolean / string / number | Yes | `true`, `false`, `1`, `0`, `"true"`, `"false"`, `"active"`, `"inactive"` | Bot on/off |

### Example — activate

```http
POST /api/admin/bots/123/active-status
Authorization: Bearer {admin_token}
Content-Type: application/json

{
  "is_active": true
}
```

### Example — deactivate

```json
{
  "is_active": false
}
```

### Success response `200`

```json
{
  "status": "success",
  "message": "Bot activated successfully",
  "bot": {
    "id": 123,
    "username": "trail_cam_mike",
    "full_name": "Mike Woods",
    "is_active": "active"
  }
}
```

Deactivate pe:

```json
{
  "status": "success",
  "message": "Bot deactivated successfully",
  "bot": {
    "id": 123,
    "username": "trail_cam_mike",
    "full_name": "Mike Woods",
    "is_active": "inactive"
  }
}
```

> DB me value enum hoti hai: `"active"` | `"inactive"` (boolean nahi).

### Error responses

| Status | When | Example |
|--------|------|---------|
| `422` | `is_active` missing | `{ "error": "is_active is required" }` |
| `422` | invalid value | `{ "error": "is_active must be true or false" }` |
| `404` | bot nahi mila / deleted / not a bot | `{ "error": "Bot not found" }` |
| `500` | server error | `{ "error": "..." }` |

---

## Frontend notes

- Toggle switch / button se `is_active: true|false` bhejo.
- Response me `bot.is_active` se UI update karo (`"active"` / `"inactive"`).
- List API (`GET /api/admin/bots`) pe pehle se `is_active` aata hai — toggle ke baad list refresh ya local state update karo.
- Soft-deleted bots (`is_delete = 1`) pe ye API `404` degi.

### Fetch example

```js
async function setBotActiveStatus(botId, isActive, token) {
  const res = await fetch(`/api/admin/bots/${botId}/active-status`, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: 'application/json',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ is_active: isActive }),
  });

  const data = await res.json();
  if (!res.ok) throw new Error(data.error || 'Failed to update bot status');
  return data;
}

// usage
await setBotActiveStatus(123, false, adminToken);
```

---

## Related

- Bot list: `GET /api/admin/bots`
- Bot detail: `GET /api/admin/bots/{id}`
- Bot creation guide: [bot-creation-frontend.md](./bot-creation-frontend.md)
