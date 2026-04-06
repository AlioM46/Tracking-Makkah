export interface ApiUser {
  id: number;
  name: string;
  email: string;
  role: 'admin' | 'driver' | string;
  bus_number?: string | null;
}

export interface AuthResponseData {
  user: ApiUser;
  token: string;
  token_type: string;
}

export interface TrackingStats {
  total_drivers: number;
  online_drivers: number;
  offline_drivers: number;
  drivers_with_notifications: number;
  online_percentage: number;
}

export interface LiveDriver {
  driver_id: number;
  driver_name: string;
  email?: string;
  bus_number?: string | null;
  coordinates: {lat: number; lng: number} | null;
  speed: number | null;
  heading: number | null;
  is_online: boolean;
  last_update?: string | null;
}

export interface LiveDriversData {
  total_online: number;
  drivers: LiveDriver[];
}

export interface DriverLocationData {
  driver_id: number;
  driver_name?: string;
  bus_number?: string | null;
  coordinates: {lat: number; lng: number} | null;
  speed: number | null;
  heading: number | null;
  is_online?: boolean;
  updated_at?: string | null;
}

export interface RouteCoordinate {
  lat: number;
  lng: number;
}

export interface RouteItem {
  id: number;
  name: string;
  is_active: boolean;
  coordinates: RouteCoordinate[];
  created_at?: string | null;
  updated_at?: string | null;
}

export interface AlertResult {
  total_drivers: number;
  success_count: number;
  failure_count: number;
}

export interface FcmStatusDriver {
  driver_id: number;
  driver_name: string;
  email: string;
  bus_number?: string | null;
  has_fcm_token: boolean;
  token_status: 'active' | 'stale' | 'missing' | string;
  fcm_token_updated_at?: string | null;
  last_location_update?: string | null;
}

export interface FcmStatusData {
  drivers: FcmStatusDriver[];
  summary: {
    total: number;
    active: number;
    stale: number;
    missing: number;
  };
}

export interface SystemHealthData {
  database: string;
  firebase: string;
  queue_connection: string;
  broadcast_connection: string;
  app_env: string;
  app_debug: boolean;
  server_time: string;
}

export interface NotificationLogItem {
  id: number;
  type: 'general' | 'route' | 'map' | string;
  title?: string | null;
  message: string;
  target_scope: 'all_drivers' | 'selected_drivers' | string;
  target_driver_ids: number[];
  total_drivers: number;
  success_count: number;
  failure_count: number;
  payload?: Record<string, unknown> | null;
  created_at?: string | null;
}

interface ApiEnvelope<T> {
  message?: string;
  data: T;
}

export class ApiError extends Error {
  status: number;
  payload: unknown;

  constructor(message: string, status: number, payload: unknown) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.payload = payload;
  }
}

const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL as string | undefined) ?? 'http://127.0.0.1:8000/api';

async function apiFetch<T>(path: string, options: RequestInit = {}): Promise<T> {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    ...options,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(options.headers ?? {}),
    },
  });

  const payload = (await response.json().catch(() => null)) as ApiEnvelope<T> | null;

  if (!response.ok || !payload) {
    if (response.status === 401 && typeof window !== 'undefined') {
      window.dispatchEvent(new CustomEvent('maps:unauthorized'));
    }
    throw new ApiError(payload?.message ?? `Request failed: ${response.status}`, response.status, payload);
  }

  return payload.data;
}

export async function loginUser(
  email: string,
  password: string,
  deviceName = 'web-client',
): Promise<AuthResponseData> {
  return apiFetch<AuthResponseData>('/auth/login', {
    method: 'POST',
    body: JSON.stringify({
      email,
      password,
      device_name: deviceName,
    }),
  });
}

export async function loginAdmin(email: string, password: string): Promise<AuthResponseData> {
  return loginUser(email, password, 'admin-dashboard');
}

export async function fetchProfile(token: string): Promise<ApiUser> {
  return apiFetch<ApiUser>('/auth/profile', {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function logout(token: string): Promise<void> {
  await apiFetch<Record<string, never>>('/auth/logout', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function updateFcmToken(token: string, fcmToken: string): Promise<void> {
  await apiFetch<null>('/auth/fcm-token', {
    method: 'PUT',
    headers: {
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify({
      fcm_token: fcmToken,
    }),
  });
}

export async function fetchTrackingStats(token: string): Promise<TrackingStats> {
  return apiFetch<TrackingStats>('/admin/tracking-stats', {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function fetchLiveDrivers(token: string): Promise<LiveDriversData> {
  return apiFetch<LiveDriversData>('/admin/live-drivers', {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function fetchDriverLocation(token: string, driverId: number): Promise<DriverLocationData> {
  return apiFetch<DriverLocationData>(`/admin/driver/${driverId}/location`, {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function fetchRoutes(token: string): Promise<RouteItem[]> {
  return apiFetch<RouteItem[]>('/routes', {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function fetchRouteById(token: string, routeId: number): Promise<RouteItem> {
  return apiFetch<RouteItem>(`/routes/${routeId}`, {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function fetchActiveRoute(token: string): Promise<RouteItem | null> {
  return apiFetch<RouteItem | null>('/routes/active', {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function createRoute(
  token: string,
  payload: {name: string; coordinates: number[][]; is_active?: boolean},
): Promise<RouteItem> {
  return apiFetch<RouteItem>('/routes', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(payload),
  });
}

export async function toggleRouteActive(token: string, routeId: number): Promise<RouteItem> {
  return apiFetch<RouteItem>(`/routes/${routeId}/toggle-active`, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function deleteRoute(token: string, routeId: number): Promise<void> {
  await apiFetch<Record<string, never>>(`/routes/${routeId}`, {
    method: 'DELETE',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function sendGeneralAlert(
  token: string,
  payload: {message: string; title?: string; data?: Record<string, unknown>; driver_ids?: number[]},
): Promise<AlertResult> {
  return apiFetch<AlertResult>('/send-alert', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(payload),
  });
}

export async function sendRouteAlert(
  token: string,
  payload: {message: string; route_data?: Record<string, unknown>; driver_ids?: number[]},
): Promise<AlertResult> {
  return apiFetch<AlertResult>('/send-route-alert', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(payload),
  });
}

export async function sendMapUpdateAlert(
  token: string,
  payload: {message: string; route_id?: number; driver_ids?: number[]},
): Promise<AlertResult> {
  return apiFetch<AlertResult>('/send-map-update', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(payload),
  });
}

export async function fetchFcmStatus(token: string): Promise<FcmStatusData> {
  return apiFetch<FcmStatusData>('/admin/fcm-status', {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function fetchSystemHealth(token: string): Promise<SystemHealthData> {
  return apiFetch<SystemHealthData>('/admin/health', {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function fetchNotificationLogs(token: string, limit = 30): Promise<{logs: NotificationLogItem[]}> {
  return apiFetch<{logs: NotificationLogItem[]}>(`/admin/notification-logs?limit=${limit}`, {
    method: 'GET',
    headers: {
      Authorization: `Bearer ${token}`,
    },
  });
}

export async function retryNotificationLog(
  token: string,
  logId: number,
): Promise<{log_id: number; total_drivers: number; success_count: number; failure_count: number}> {
  return apiFetch<{log_id: number; total_drivers: number; success_count: number; failure_count: number}>(
    `/admin/notification-logs/${logId}/retry`,
    {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${token}`,
      },
    },
  );
}
