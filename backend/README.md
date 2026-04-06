# GPS Routing System - Laravel Backend API

A Laravel-based backend API for a GPS Routing System with role-based authentication using Laravel Sanctum, PostGIS for geospatial data, and real-time broadcasting.

## Technical Stack

- **Framework**: Laravel 11.x
- **Database**: PostgreSQL with PostGIS extension
- **Authentication**: Laravel Sanctum
- **Real-time**: Laravel Reverb / Pusher

## Requirements

- PHP 8.2+
- PostgreSQL 14+ with PostGIS extension
- Composer

## Installation

1. Clone the repository:
```bash
git clone <repository-url>
cd maps-back
```

2. Install dependencies:
```bash
composer install
```

3. Copy environment file:
```bash
cp .env.example .env
```

4. Generate application key:
```bash
php artisan key:generate
```

5. Configure your database in `.env`:
```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=gps_routing
DB_USERNAME=postgres
DB_PASSWORD=your_password
```

6. Run migrations:
```bash
php artisan migrate
```

7. Seed the database (optional):
```bash
php artisan db:seed
```

## API Endpoints

### Public Routes

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/api/auth/register` | Register a new user |
| POST | `/api/auth/login` | Login and get token |

### Protected Routes (Require Authentication)

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/api/auth/logout` | Logout (revoke current token) |
| POST | `/api/auth/logout-all` | Logout from all devices |
| GET | `/api/auth/profile` | Get authenticated user profile |
| PUT | `/api/auth/profile` | Update profile |
| PUT | `/api/auth/password` | Update password |
| PUT | `/api/auth/fcm-token` | Save current device FCM token for authenticated user |

### Admin Only Routes

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/admin/dashboard` | Admin dashboard with stats |
| GET | `/api/admin/health` | System health status |
| GET | `/api/admin/fcm-status` | FCM token status per driver |
| GET | `/api/admin/notification-logs` | Notification delivery logs |
| POST | `/api/admin/notification-logs/{id}/retry` | Retry notification from log |

### Driver Only Routes

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/driver/dashboard` | Driver dashboard |

### Route Management (Admin Only)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/routes` | List all routes |
| POST | `/api/routes` | Create a new route |
| GET | `/api/routes/{id}` | Get a specific route |
| POST | `/api/routes/{id}/toggle-active` | Toggle route active status |
| DELETE | `/api/routes/{id}` | Delete a route |

### Alert Routes (Admin Only)

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/api/send-alert` | Send general alert (supports optional `driver_ids`) |
| POST | `/api/send-route-alert` | Send route alert (supports optional `driver_ids`) |
| POST | `/api/send-map-update` | Send map update alert (supports optional `driver_ids`) |

### Route (All Authenticated Users)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/routes/active` | Get the latest active route |

## Authentication

### Register
```bash
curl -X POST http://localhost:8000/api/auth/register \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password123",
    "password_confirmation": "password123",
    "role": "driver",
    "bus_number": "BUS-100"
  }'
```

### Login
```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "email": "john@example.com",
    "password": "password123"
  }'
```

### Using the Token
Include the token in subsequent requests:
```bash
curl -X GET http://localhost:8000/api/auth/profile \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json"
```

## User Roles

- **admin**: Full access to admin routes and resources
- **driver**: Access to driver-specific routes, can have a `bus_number`

## Route API Usage

### Create a Route
```bash
curl -X POST http://localhost:8000/api/routes \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "name": "Downtown Route",
    "coordinates": [
      [40.7128, -74.0060],
      [40.7580, -73.9855],
      [40.7614, -73.9776]
    ],
    "is_active": true
  }'
```

### Response Format
```json
{
  "message": "Route created successfully.",
  "data": {
    "id": 1,
    "name": "Downtown Route",
    "is_active": true,
    "coordinates": [
      {"lat": 40.7128, "lng": -74.0060},
      {"lat": 40.7580, "lng": -73.9855},
      {"lat": 40.7614, "lng": -73.9776}
    ],
    "created_at": "2024-01-01T12:00:00.000000Z",
    "updated_at": "2024-01-01T12:00:00.000000Z"
  }
}
```

### Get Active Route
```bash
curl -X GET http://localhost:8000/api/routes/active \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json"
```

## Real-time Broadcasting

When a route is created or updated, a `RouteUpdated` event is broadcast to the `navigation` channel.

### Channel: `navigation`
### Event: `route.updated`

**Payload:**
```json
{
  "route_id": 1,
  "name": "Downtown Route",
  "is_active": true,
  "coordinates": [
    {"lat": 40.7128, "lng": -74.0060},
    {"lat": 40.7580, "lng": -73.9855}
  ],
  "updated_at": "2024-01-01T12:00:00.000000Z"
}
```

### Flutter/React Integration
```javascript
// Using Laravel Echo (JavaScript)
Echo.channel('navigation')
    .listen('.route.updated', (e) => {
        console.log('Route updated:', e.coordinates);
    });
```

## FCM Push Notifications (Real Flow)

Use this flow for real delivery to each driver device/browser:

1. Driver logs in using `/api/auth/login`.
2. Driver app requests notification permission and generates a Web FCM token.
3. Driver app sends token to backend:

```bash
curl -X PUT http://localhost:8000/api/auth/fcm-token \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "fcm_token": "REAL_DEVICE_TOKEN_HERE"
  }'
```

4. Admin sends notifications using:
- `POST /api/send-alert`
- `POST /api/send-route-alert`
- `POST /api/send-map-update`

Notes:
- `success_count` means FCM accepted delivery for those tokens.
- For production behavior, each driver must store their own token (never share one token across all drivers).

## Project Structure

```
app/
├── Events/
│   └── RouteUpdated.php
├── Exceptions/
│   └── Handler.php
├── Http/
│   ├── Controllers/
│   │   ├── Controller.php
│   │   └── Api/
│   │       ├── AuthController.php
│   │       └── RouteController.php
│   ├── Middleware/
│   │   └── CheckRole.php
│   ├── Requests/
│   │   ├── Auth/
│   │   │   ├── LoginRequest.php
│   │   │   ├── RegisterRequest.php
│   │   │   ├── UpdatePasswordRequest.php
│   │   │   └── UpdateProfileRequest.php
│   │   └── Route/
│   │       └── StoreRouteRequest.php
│   └── Resources/
│       ├── RouteResource.php
│       └── UserResource.php
├── Models/
│   ├── Route.php
│   └── User.php
├── Providers/
│   └── AppServiceProvider.php
└── Services/
    ├── AuthService.php
    ├── PostGISService.php
    └── RouteService.php

database/
├── factories/
│   ├── RouteFactory.php
│   └── UserFactory.php
├── migrations/
│   ├── 2024_01_01_000000_enable_postgis_extension.php
│   ├── 2024_01_01_000001_create_users_table.php
│   ├── 2024_01_01_000002_create_personal_access_tokens_table.php
│   └── 2024_01_01_000003_create_routes_table.php
└── seeders/
    └── DatabaseSeeder.php

routes/
├── api.php
└── channels.php
```

## Default Users (After Seeding)

| Email | Password | Role |
|-------|----------|------|
| admin@example.com | password | admin |
| driver1@example.com | password | driver |
| driver2@example.com | password | driver |

## License

MIT License
