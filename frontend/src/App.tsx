import {FormEvent, useEffect, useMemo, useState} from 'react';
import {
  LayoutDashboard,
  Map as MapIcon,
  Bus,
  Users,
  BellRing,
  Plus,
  TriangleAlert,
  ShieldAlert,
  Send,
  Menu,
  X,
  Circle,
  Minus,
  LogOut,
  type LucideIcon,
} from 'lucide-react';
import {AnimatePresence, motion} from 'motion/react';
import type {LatLngBoundsExpression, LatLngExpression} from 'leaflet';
import {CircleMarker, MapContainer, Polyline, Popup, TileLayer, useMap} from 'react-leaflet';
import {
  createRoute,
  deleteRoute,
  fetchDriverLocation,
  fetchFcmStatus,
  fetchLiveDrivers,
  fetchNotificationLogs,
  fetchProfile,
  fetchRouteById,
  fetchRoutes,
  fetchTrackingStats,
  fetchSystemHealth,
  fetchActiveRoute,
  loginAdmin,
  loginUser,
  logout,
  retryNotificationLog,
  sendGeneralAlert,
  sendMapUpdateAlert,
  sendRouteAlert,
  toggleRouteActive,
  updateFcmToken,
  type AlertResult,
  type ApiUser,
  type DriverLocationData,
  type FcmStatusData,
  type LiveDriver,
  type NotificationLogItem,
  type RouteItem,
  type SystemHealthData,
  type TrackingStats,
} from './lib/api';
import {clearSession, readSession, saveSession} from './lib/auth';
import {getWebFcmToken, subscribeToForegroundMessages} from './lib/firebase';

type ActiveTab = 'dashboard' | 'routes' | 'buses' | 'drivers' | 'reports';

interface MenuItem {
  id: ActiveTab;
  label: string;
  icon: LucideIcon;
}

interface ToolbarButtonProps {
  icon: LucideIcon;
  label: string;
  color: string;
  bgColor: string;
}

interface SessionState {
  token: string;
  user: ApiUser;
}

type MapFocusState =
  | {type: 'route'; bounds: LatLngBoundsExpression}
  | {type: 'driver'; center: [number, number]}
  | null;

export default function App() {
  const isDriverPath = window.location.pathname.startsWith('/driver');
  return isDriverPath ? <DriverWebApp /> : <AdminApp />;
}

function AdminApp() {
  const [session, setSession] = useState<SessionState | null>(null);
  const [isBootstrapping, setIsBootstrapping] = useState(true);
  const [authError, setAuthError] = useState<string>('');
  const [isSubmitting, setIsSubmitting] = useState(false);

  useEffect(() => {
    const savedSession = readSession();

    if (!savedSession) {
      setIsBootstrapping(false);
      return;
    }

    fetchProfile(savedSession.token)
      .then((user) => {
        if (user.role !== 'admin') {
          throw new Error('هذا الحساب ليس مسؤول نظام.');
        }

        const nextSession = {token: savedSession.token, user};
        setSession(nextSession);
        saveSession(nextSession);
      })
      .catch(() => {
        clearSession();
      })
      .finally(() => {
        setIsBootstrapping(false);
      });
  }, []);

  useEffect(() => {
    const handleUnauthorized = () => {
      clearSession();
      setSession(null);
    };

    window.addEventListener('maps:unauthorized', handleUnauthorized);
    return () => {
      window.removeEventListener('maps:unauthorized', handleUnauthorized);
    };
  }, []);

  const appTitle = useMemo(() => 'نظام مسار الحج الذكي', []);

  async function handleLogin(event: FormEvent<HTMLFormElement>): Promise<void> {
    event.preventDefault();
    setAuthError('');
    setIsSubmitting(true);

    const formData = new FormData(event.currentTarget);
    const email = String(formData.get('email') ?? '').trim();
    const password = String(formData.get('password') ?? '');

    try {
      const auth = await loginAdmin(email, password);

      if (auth.user.role !== 'admin') {
        throw new Error('هذا الحساب ليس لديه صلاحية لوحة الإدارة.');
      }

      const nextSession = {token: auth.token, user: auth.user};
      setSession(nextSession);
      saveSession(nextSession);
    } catch (error) {
      setAuthError(error instanceof Error ? error.message : 'فشل تسجيل الدخول.');
    } finally {
      setIsSubmitting(false);
    }
  }

  async function handleLogout(): Promise<void> {
    if (session?.token) {
      try {
        await logout(session.token);
      } catch {
        // Keep local logout resilient even if API logout fails.
      }
    }

    clearSession();
    setSession(null);
  }

  if (isBootstrapping) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-gray-100 text-navy" dir="rtl">
        <p className="text-lg font-semibold">جاري التحقق من الجلسة...</p>
      </div>
    );
  }

  if (!session) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-gray-100 p-6" dir="rtl">
        <form
          onSubmit={handleLogin}
          className="w-full max-w-md space-y-4 rounded-2xl border border-gray-200 bg-white p-6 shadow-xl"
        >
          <div className="space-y-1 text-right">
            <h1 className="text-2xl font-bold text-navy">{appTitle}</h1>
            <p className="text-sm text-gray-500">تسجيل دخول مسؤول النظام</p>
          </div>

          <label className="block space-y-1 text-right">
            <span className="text-sm font-semibold text-gray-700">البريد الإلكتروني</span>
            <input
              name="email"
              type="email"
              required
              autoComplete="email"
              className="w-full rounded-xl border border-gray-300 px-3 py-2 outline-none transition focus:border-emerald"
            />
          </label>

          <label className="block space-y-1 text-right">
            <span className="text-sm font-semibold text-gray-700">كلمة المرور</span>
            <input
              name="password"
              type="password"
              required
              autoComplete="current-password"
              className="w-full rounded-xl border border-gray-300 px-3 py-2 outline-none transition focus:border-emerald"
            />
          </label>

          {authError ? (
            <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-danger">{authError}</p>
          ) : null}

          <button
            type="submit"
            disabled={isSubmitting}
            className="w-full rounded-xl bg-emerald px-4 py-2 font-bold text-white transition hover:bg-emerald/90 disabled:cursor-not-allowed disabled:opacity-60"
          >
            {isSubmitting ? 'جاري تسجيل الدخول...' : 'دخول'}
          </button>
        </form>
      </div>
    );
  }

  return <Dashboard token={session.token} user={session.user} onLogout={handleLogout} />;
}

function Dashboard({token, user, onLogout}: {token: string; user: ApiUser; onLogout: () => void}) {
  const [activeTab, setActiveTab] = useState<ActiveTab>('dashboard');
  const [isSidebarOpen, setIsSidebarOpen] = useState(true);
  const [notifications, setNotifications] = useState<string[]>([
    'الباص 102 دخل المسار',
    'تم تحديث طريق عرفات',
    'تنبيه: ازدحام عند مدخل منى',
    'الباص 205 وصل إلى المحطة',
  ]);
  const [stats, setStats] = useState<TrackingStats | null>(null);
  const [liveDrivers, setLiveDrivers] = useState<LiveDriver[]>([]);
  const [selectedDriver, setSelectedDriver] = useState<number | null>(null);
  const [selectedDriverLocation, setSelectedDriverLocation] = useState<DriverLocationData | null>(null);
  const [isOpsLoading, setIsOpsLoading] = useState(true);
  const [isDriverLoading, setIsDriverLoading] = useState(false);
  const [opsError, setOpsError] = useState('');
  const [routes, setRoutes] = useState<RouteItem[]>([]);
  const [activeRoute, setActiveRoute] = useState<RouteItem | null>(null);
  const [selectedRoute, setSelectedRoute] = useState<RouteItem | null>(null);
  const [isRoutesLoading, setIsRoutesLoading] = useState(true);
  const [routeError, setRouteError] = useState('');
  const [isRouteActionLoading, setIsRouteActionLoading] = useState(false);
  const [newRouteName, setNewRouteName] = useState('');
  const [newRouteCoordsText, setNewRouteCoordsText] = useState('');
  const [alertType, setAlertType] = useState<'general' | 'route' | 'map'>('general');
  const [alertTitle, setAlertTitle] = useState('تنبيه');
  const [alertMessage, setAlertMessage] = useState('');
  const [alertRouteId, setAlertRouteId] = useState<string>('');
  const [alertDriverIdsText, setAlertDriverIdsText] = useState('');
  const [isAlertSending, setIsAlertSending] = useState(false);
  const [alertError, setAlertError] = useState('');
  const [alertResult, setAlertResult] = useState<AlertResult | null>(null);
  const [fcmStatusData, setFcmStatusData] = useState<FcmStatusData | null>(null);
  const [healthData, setHealthData] = useState<SystemHealthData | null>(null);
  const [notificationLogs, setNotificationLogs] = useState<NotificationLogItem[]>([]);
  const [isLogsLoading, setIsLogsLoading] = useState(false);
  const [mapFocus, setMapFocus] = useState<MapFocusState>(null);

  useEffect(() => {
    const intervalId = window.setInterval(() => {
      setNotifications((prevNotifications) => {
        if (prevNotifications.length === 0) {
          return prevNotifications;
        }

        const nextNotifications = [...prevNotifications];
        const firstNotification = nextNotifications.shift();

        if (firstNotification) {
          nextNotifications.push(firstNotification);
        }

        return nextNotifications;
      });
    }, 3000);

    return () => window.clearInterval(intervalId);
  }, []);

  useEffect(() => {
    let unsubscribe: (() => void) | null = null;

    void subscribeToForegroundMessages((payload) => {
      const title = payload.notification?.title ?? 'تنبيه جديد';
      const body = payload.notification?.body ?? '';
      const item = body ? `${title}: ${body}` : title;

      setNotifications((previous) => [item, ...previous].slice(0, 10));
    })
      .then((off) => {
        unsubscribe = off;
      })
      .catch(() => {
        // Messaging might not be supported in some local/dev contexts.
      });

    return () => {
      if (unsubscribe) {
        unsubscribe();
      }
    };
  }, []);

  async function loadOpsData(): Promise<void> {
    setOpsError('');
    setIsOpsLoading(true);

    try {
      const [statsResponse, driversResponse] = await Promise.all([
        fetchTrackingStats(token),
        fetchLiveDrivers(token),
      ]);

      setStats(statsResponse);
      setLiveDrivers(driversResponse.drivers);
    } catch (error) {
      setOpsError(error instanceof Error ? error.message : 'فشل تحميل بيانات التتبع.');
    } finally {
      setIsOpsLoading(false);
    }
  }

  useEffect(() => {
    loadOpsData();
  }, [token]);

  async function loadSupportPanels(): Promise<void> {
    try {
      const [fcmStatus, health, logsPayload] = await Promise.all([
        fetchFcmStatus(token),
        fetchSystemHealth(token),
        fetchNotificationLogs(token, 30),
      ]);

      setFcmStatusData(fcmStatus);
      setHealthData(health);
      setNotificationLogs(logsPayload.logs);
    } catch (error) {
      setOpsError(error instanceof Error ? error.message : 'فشل تحميل لوحات الحالة.');
    }
  }

  useEffect(() => {
    void loadSupportPanels();
  }, [token]);

  async function loadRouteData(): Promise<void> {
    setRouteError('');
    setIsRoutesLoading(true);

    try {
      const [allRoutes, currentActiveRoute] = await Promise.all([
        fetchRoutes(token),
        fetchActiveRoute(token).catch(() => null),
      ]);

      setRoutes(allRoutes);
      setActiveRoute(currentActiveRoute);

      if (selectedRoute) {
        const refreshedSelected = allRoutes.find((route) => route.id === selectedRoute.id) ?? null;
        setSelectedRoute(refreshedSelected);
      }
    } catch (error) {
      setRouteError(error instanceof Error ? error.message : 'فشل تحميل بيانات المسارات.');
    } finally {
      setIsRoutesLoading(false);
    }
  }

  useEffect(() => {
    loadRouteData();
  }, [token]);

  function focusRouteOnMap(route: RouteItem): void {
    const bounds = route.coordinates.map((point) => [point.lat, point.lng] as [number, number]);
    if (bounds.length > 1) {
      setMapFocus({type: 'route', bounds});
    }
  }

  async function handleSelectDriver(driverId: number): Promise<void> {
    setSelectedDriver(driverId);
    setActiveTab('drivers');
    setOpsError('');
    setIsDriverLoading(true);

    const liveDriver = liveDrivers.find((driver) => driver.driver_id === driverId);
    if (liveDriver?.coordinates) {
      setMapFocus({type: 'driver', center: [liveDriver.coordinates.lat, liveDriver.coordinates.lng]});
    }

    try {
      const locationData = await fetchDriverLocation(token, driverId);
      setSelectedDriverLocation(locationData);
      if (locationData.coordinates) {
        setMapFocus({type: 'driver', center: [locationData.coordinates.lat, locationData.coordinates.lng]});
      }
    } catch (error) {
      setSelectedDriverLocation(null);
      setOpsError(error instanceof Error ? error.message : 'فشل تحميل موقع السائق.');
    } finally {
      setIsDriverLoading(false);
    }
  }

  function parseCoordinates(text: string): number[][] {
    const lines = text
      .split('\n')
      .map((line) => line.trim())
      .filter(Boolean);

    const parsed = lines.map((line) => {
      const [latPart, lngPart] = line.split(',').map((segment) => segment.trim());
      const lat = Number(latPart);
      const lng = Number(lngPart);

      if (Number.isNaN(lat) || Number.isNaN(lng)) {
        throw new Error('صيغة الإحداثيات غير صحيحة. استخدم: lat,lng في كل سطر.');
      }

      return [lat, lng];
    });

    if (parsed.length < 2) {
      throw new Error('أدخل نقطتين على الأقل لإنشاء مسار.');
    }

    return parsed;
  }

  async function handleCreateRoute(): Promise<void> {
    setRouteError('');
    setIsRouteActionLoading(true);

    try {
      const coordinates = parseCoordinates(newRouteCoordsText);
      await createRoute(token, {
        name: newRouteName.trim(),
        coordinates,
        is_active: false,
      });

      setNewRouteName('');
      setNewRouteCoordsText('');
      await loadRouteData();
    } catch (error) {
      setRouteError(error instanceof Error ? error.message : 'فشل إنشاء المسار.');
    } finally {
      setIsRouteActionLoading(false);
    }
  }

  async function handleToggleRoute(routeId: number): Promise<void> {
    if (!window.confirm('هل تريد تبديل حالة هذا المسار؟')) {
      return;
    }

    setRouteError('');
    setIsRouteActionLoading(true);

    try {
      await toggleRouteActive(token, routeId);
      await loadRouteData();
    } catch (error) {
      setRouteError(error instanceof Error ? error.message : 'فشل تحديث حالة المسار.');
    } finally {
      setIsRouteActionLoading(false);
    }
  }

  async function handleDeleteRoute(routeId: number): Promise<void> {
    if (!window.confirm('هل أنت متأكد من حذف هذا المسار؟ لا يمكن التراجع.')) {
      return;
    }

    setRouteError('');
    setIsRouteActionLoading(true);

    try {
      await deleteRoute(token, routeId);
      if (selectedRoute?.id === routeId) {
        setSelectedRoute(null);
      }
      await loadRouteData();
    } catch (error) {
      setRouteError(error instanceof Error ? error.message : 'فشل حذف المسار.');
    } finally {
      setIsRouteActionLoading(false);
    }
  }

  async function handleSelectRoute(routeId: number): Promise<void> {
    setRouteError('');
    setActiveTab('routes');

    const routeFromList = routes.find((route) => route.id === routeId);
    if (routeFromList) {
      setSelectedRoute(routeFromList);
      focusRouteOnMap(routeFromList);
      return;
    }

    try {
      const route = await fetchRouteById(token, routeId);
      setSelectedRoute(route);
      focusRouteOnMap(route);
    } catch (error) {
      setRouteError(error instanceof Error ? error.message : 'فشل جلب تفاصيل المسار.');
    }
  }

  async function handleSendAlert(): Promise<void> {
    setAlertError('');
    setIsAlertSending(true);
    setAlertResult(null);

    try {
      const driverIds = alertDriverIdsText
        .split(',')
        .map((value) => Number(value.trim()))
        .filter((value) => Number.isInteger(value) && value > 0);

      let result: AlertResult;

      if (alertType === 'general') {
        result = await sendGeneralAlert(token, {
          title: alertTitle.trim() || 'تنبيه',
          message: alertMessage.trim(),
          driver_ids: driverIds.length ? driverIds : undefined,
        });
      } else if (alertType === 'route') {
        result = await sendRouteAlert(token, {
          message: alertMessage.trim(),
          driver_ids: driverIds.length ? driverIds : undefined,
          route_data: alertRouteId
            ? {
                route_id: Number(alertRouteId),
              }
            : undefined,
        });
      } else {
        result = await sendMapUpdateAlert(token, {
          message: alertMessage.trim(),
          route_id: alertRouteId ? Number(alertRouteId) : undefined,
          driver_ids: driverIds.length ? driverIds : undefined,
        });
      }

      setAlertResult(result);
      setAlertMessage('');
      await loadSupportPanels();
    } catch (error) {
      setAlertError(error instanceof Error ? error.message : 'فشل إرسال التنبيه.');
    } finally {
      setIsAlertSending(false);
    }
  }

  async function handleRetryLog(logId: number): Promise<void> {
    setIsLogsLoading(true);
    setAlertError('');

    try {
      await retryNotificationLog(token, logId);
      await loadSupportPanels();
    } catch (error) {
      setAlertError(error instanceof Error ? error.message : 'فشل إعادة الإرسال.');
    } finally {
      setIsLogsLoading(false);
    }
  }

  const menuItems: MenuItem[] = [
    {id: 'dashboard', label: 'نظرة عامة', icon: LayoutDashboard},
    {id: 'routes', label: 'إدارة المسارات', icon: MapIcon},
    {id: 'buses', label: 'تتبع الحافلات', icon: Bus},
    {id: 'drivers', label: 'إدارة السائقين', icon: Users},
    {id: 'reports', label: 'التنبيهات والتقارير', icon: BellRing},
  ];

  const mapCenter = useMemo<LatLngExpression>(() => {
    if (selectedDriverLocation?.coordinates) {
      return [selectedDriverLocation.coordinates.lat, selectedDriverLocation.coordinates.lng];
    }

    const firstLiveDriver = liveDrivers.find((driver) => driver.coordinates);
    if (firstLiveDriver?.coordinates) {
      return [firstLiveDriver.coordinates.lat, firstLiveDriver.coordinates.lng];
    }

    if (activeRoute?.coordinates?.length) {
      return [activeRoute.coordinates[0].lat, activeRoute.coordinates[0].lng];
    }

    return [21.4225, 39.8262];
  }, [selectedDriverLocation, liveDrivers, activeRoute]);

  return (
    <div className="flex h-screen w-full overflow-hidden bg-gray-100 font-sans" dir="rtl">
      <motion.aside
        initial={false}
        animate={{width: isSidebarOpen ? 280 : 80}}
        className="relative z-50 flex flex-col bg-navy text-white shadow-2xl"
      >
        <div className="flex items-center gap-3 border-b border-white/10 p-6">
          <div className="shrink-0 rounded-lg bg-emerald p-2 shadow-lg">
            <MapIcon className="h-6 w-6 text-white" />
          </div>
          {isSidebarOpen && (
            <motion.h1
              initial={{opacity: 0}}
              animate={{opacity: 1}}
              className="text-lg font-bold leading-tight"
            >
              نظام مسار الحج الذكي
            </motion.h1>
          )}
        </div>

        <nav className="flex-1 space-y-2 px-3 py-6">
          {menuItems.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => setActiveTab(item.id)}
              className={`group flex w-full items-center gap-4 rounded-xl p-3 transition-all duration-200 ${
                activeTab === item.id
                  ? 'bg-emerald text-white shadow-lg'
                  : 'text-gray-400 hover:bg-white/5 hover:text-white'
              }`}
            >
              <item.icon
                className={`h-6 w-6 shrink-0 ${activeTab === item.id ? 'text-white' : 'group-hover:text-emerald'}`}
              />
              {isSidebarOpen && (
                <motion.span
                  initial={{opacity: 0, x: 10}}
                  animate={{opacity: 1, x: 0}}
                  className="font-medium"
                >
                  {item.label}
                </motion.span>
              )}
            </button>
          ))}
        </nav>

        <div className="border-t border-white/10 p-6">
          <div className="mb-3 flex items-center gap-3 rounded-xl bg-white/5 p-3">
            <div className="relative">
              <Circle className="h-3 w-3 animate-pulse fill-emerald text-emerald" />
              <div className="absolute inset-0 animate-ping rounded-full bg-emerald opacity-20" />
            </div>
            {isSidebarOpen && (
              <motion.span
                initial={{opacity: 0}}
                animate={{opacity: 1}}
                className="text-sm font-medium text-emerald"
              >
                السيرفر متصل
              </motion.span>
            )}
          </div>
          <button
            type="button"
            onClick={onLogout}
            className="flex w-full items-center justify-center gap-2 rounded-xl bg-white/10 px-3 py-2 text-sm font-semibold text-white transition hover:bg-white/20"
          >
            <LogOut className="h-4 w-4" />
            {isSidebarOpen ? 'تسجيل الخروج' : ''}
          </button>
        </div>

        <button
          type="button"
          onClick={() => setIsSidebarOpen((prevValue) => !prevValue)}
          className="absolute -left-4 top-1/2 -translate-y-1/2 rounded-full border border-white/10 bg-navy p-1.5 text-white shadow-xl transition-colors hover:bg-emerald"
        >
          {isSidebarOpen ? <X className="h-4 w-4" /> : <Menu className="h-4 w-4" />}
        </button>
      </motion.aside>

      <main className="relative flex-1">
        <div className="absolute right-6 top-6 z-40 w-96 space-y-3">
          <div className="rounded-xl border border-white/30 bg-white/90 px-4 py-3 text-right shadow-lg backdrop-blur-md">
            <p className="text-xs text-gray-500">المسؤول الحالي</p>
            <p className="text-sm font-bold text-navy">{user.name}</p>
          </div>

          <div className="rounded-2xl border border-white/40 bg-white/95 p-4 shadow-2xl backdrop-blur-md">
            <div className="mb-3 flex items-center justify-between">
              <h2 className="text-sm font-bold text-navy">لوحة التتبع المباشر</h2>
              <button
                type="button"
                onClick={() => void loadOpsData()}
                className="rounded-lg bg-emerald px-2 py-1 text-xs font-semibold text-white transition hover:bg-emerald/90"
              >
                تحديث
              </button>
            </div>

            {isOpsLoading ? <p className="text-xs text-gray-500">جاري التحميل...</p> : null}
            {opsError ? <p className="mb-2 rounded bg-red-50 p-2 text-xs text-danger">{opsError}</p> : null}

            {!isOpsLoading && stats ? (
              <div className="mb-3 grid grid-cols-2 gap-2 text-xs">
                <StatCard label="إجمالي السائقين" value={stats.total_drivers} />
                <StatCard label="المتصلون الآن" value={stats.online_drivers} />
                <StatCard label="غير المتصلين" value={stats.offline_drivers} />
                <StatCard label="نسبة الاتصال" value={`${stats.online_percentage}%`} />
              </div>
            ) : null}

            <div className="space-y-2">
              <p className="text-xs font-semibold text-gray-500">السائقون النشطون</p>
              <div className="max-h-48 space-y-2 overflow-y-auto">
                {liveDrivers.length === 0 && !isOpsLoading ? (
                  <p className="text-xs text-gray-500">لا يوجد سائقون متصلون حالياً.</p>
                ) : null}

                {liveDrivers.map((driver) => (
                  <button
                    key={driver.driver_id}
                    type="button"
                    onClick={() => void handleSelectDriver(driver.driver_id)}
                    className={`w-full rounded-xl border p-2 text-right text-xs transition ${
                      selectedDriver === driver.driver_id
                        ? 'border-emerald bg-emerald/10'
                        : 'border-gray-200 bg-white hover:bg-gray-50'
                    }`}
                  >
                    <p className="font-bold text-navy">{driver.driver_name}</p>
                    <p className="text-gray-500">{driver.bus_number ?? 'بدون رقم باص'}</p>
                  </button>
                ))}
              </div>

              {selectedDriver ? (
                <div className="rounded-xl border border-gray-200 bg-gray-50 p-2 text-xs text-gray-700">
                  {isDriverLoading ? (
                    <p>جاري تحميل موقع السائق...</p>
                  ) : selectedDriverLocation?.coordinates ? (
                    <>
                      <p>خط العرض: {selectedDriverLocation.coordinates.lat}</p>
                      <p>خط الطول: {selectedDriverLocation.coordinates.lng}</p>
                      <p>السرعة: {selectedDriverLocation.speed ?? '-'} كم/س</p>
                    </>
                  ) : (
                    <p>لا توجد بيانات موقع متاحة.</p>
                  )}
                </div>
              ) : null}
            </div>
          </div>
        </div>

        <div className="absolute inset-0 z-0 overflow-hidden">
          <MapContainer center={mapCenter} zoom={13} className="h-full w-full">
            <MapFocusController focus={mapFocus} fallbackCenter={mapCenter} />
            <TileLayer
              attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
              url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
            />

            {routes
              .filter((route) => route.coordinates.length > 1)
              .map((route) => (
                <Polyline
                  key={route.id}
                  positions={route.coordinates.map((point) => [point.lat, point.lng] as [number, number])}
                  eventHandlers={{
                    click: () => {
                      setSelectedRoute(route);
                      setActiveTab('routes');
                      focusRouteOnMap(route);
                    },
                  }}
                  pathOptions={{
                    color:
                      selectedRoute?.id === route.id
                        ? '#ef4444'
                        : route.is_active
                          ? '#10b981'
                          : '#475569',
                    weight: selectedRoute?.id === route.id ? 7 : route.is_active ? 6 : 4,
                    opacity: route.is_active || selectedRoute?.id === route.id ? 0.95 : 0.55,
                  }}
                >
                  <Popup>{route.name}</Popup>
                </Polyline>
              ))}

            {liveDrivers
              .filter((driver) => driver.coordinates)
              .map((driver) => (
                <CircleMarker
                  key={driver.driver_id}
                  center={[driver.coordinates!.lat, driver.coordinates!.lng]}
                  eventHandlers={{
                    click: () => {
                      void handleSelectDriver(driver.driver_id);
                    },
                  }}
                  radius={selectedDriver === driver.driver_id ? 10 : 7}
                  pathOptions={{
                    color: selectedDriver === driver.driver_id ? '#ef4444' : '#1a2e35',
                    fillColor: selectedDriver === driver.driver_id ? '#ef4444' : '#10b981',
                    fillOpacity: 0.95,
                    weight: 2,
                  }}
                >
                  <Popup>
                    <div dir="rtl" className="text-right text-xs">
                      <p className="font-bold">{driver.driver_name}</p>
                      <p>{driver.bus_number ?? 'بدون رقم باص'}</p>
                      <p>السرعة: {driver.speed ?? '-'} كم/س</p>
                    </div>
                  </Popup>
                </CircleMarker>
              ))}
          </MapContainer>
        </div>

        <div className="absolute left-6 top-6 z-40 flex w-[26rem] max-w-[90vw] flex-col gap-4">
          <div className="flex flex-col gap-2 rounded-2xl border border-white/20 bg-white/90 p-2 shadow-2xl backdrop-blur-md">
            <ToolbarButton icon={Plus} label="رسم مسار جديد" color="text-blue-600" bgColor="bg-blue-50" />
            <ToolbarButton icon={ShieldAlert} label="تحديد مخرج طوارئ" color="text-danger" bgColor="bg-red-50" />
            <ToolbarButton icon={TriangleAlert} label="إضافة تحذير طريق" color="text-warning" bgColor="bg-amber-50" />
          </div>

          <button
            type="button"
            className="group flex items-center gap-3 rounded-2xl bg-emerald px-6 py-4 text-white shadow-xl transition-all hover:scale-105 hover:bg-emerald/90 active:scale-95"
          >
            <Send className="h-5 w-5 transition-transform group-hover:translate-x-1" />
            <span className="text-lg font-bold">نشر المسار للسائقين</span>
          </button>

          {activeTab === 'routes' ? (
            <div className="rounded-2xl border border-white/40 bg-white/95 p-4 shadow-2xl backdrop-blur-md">
              <div className="mb-3 flex items-center justify-between">
                <h2 className="text-sm font-bold text-navy">إدارة المسارات</h2>
                <button
                  type="button"
                  onClick={() => void loadRouteData()}
                  className="rounded-lg bg-emerald px-2 py-1 text-xs font-semibold text-white transition hover:bg-emerald/90"
                >
                  تحديث
                </button>
              </div>

              {isRoutesLoading ? <p className="mb-2 text-xs text-gray-500">جاري تحميل المسارات...</p> : null}
              {routeError ? <p className="mb-2 rounded bg-red-50 p-2 text-xs text-danger">{routeError}</p> : null}

              <div className="mb-3 rounded-xl border border-emerald/20 bg-emerald/5 p-2 text-xs text-navy">
                <p className="font-semibold">المسار النشط:</p>
                <p>{activeRoute ? activeRoute.name : 'لا يوجد مسار نشط حالياً'}</p>
              </div>

              <div className="mb-3 space-y-2 rounded-xl border border-gray-200 bg-gray-50 p-3">
                <p className="text-xs font-semibold text-gray-700">إنشاء مسار جديد</p>
                <input
                  value={newRouteName}
                  onChange={(event) => setNewRouteName(event.target.value)}
                  placeholder="اسم المسار"
                  className="w-full rounded-lg border border-gray-300 px-2 py-1 text-xs outline-none focus:border-emerald"
                />
                <textarea
                  value={newRouteCoordsText}
                  onChange={(event) => setNewRouteCoordsText(event.target.value)}
                  placeholder={'lat,lng\nlat,lng'}
                  rows={4}
                  className="w-full rounded-lg border border-gray-300 px-2 py-1 text-xs outline-none focus:border-emerald"
                />
                <button
                  type="button"
                  disabled={isRouteActionLoading || !newRouteName.trim() || !newRouteCoordsText.trim()}
                  onClick={() => void handleCreateRoute()}
                  className="w-full rounded-lg bg-emerald px-3 py-2 text-xs font-bold text-white transition hover:bg-emerald/90 disabled:cursor-not-allowed disabled:opacity-60"
                >
                  إنشاء المسار
                </button>
              </div>

              <div className="max-h-56 space-y-2 overflow-y-auto">
                {routes.map((route) => (
                  <div key={route.id} className="rounded-xl border border-gray-200 bg-white p-2 text-xs">
                    <button
                      type="button"
                      onClick={() => void handleSelectRoute(route.id)}
                      className="w-full text-right"
                    >
                      <p className="font-bold text-navy">{route.name}</p>
                      <p className="text-gray-500">
                        {route.coordinates.length} نقطة • {route.is_active ? 'نشط' : 'غير نشط'}
                      </p>
                    </button>
                    <div className="mt-2 flex gap-2">
                      <button
                        type="button"
                        disabled={isRouteActionLoading}
                        onClick={() => void handleToggleRoute(route.id)}
                        className="flex-1 rounded-md bg-blue-50 px-2 py-1 text-[11px] font-semibold text-blue-700 transition hover:bg-blue-100 disabled:opacity-60"
                      >
                        تبديل الحالة
                      </button>
                      <button
                        type="button"
                        disabled={isRouteActionLoading}
                        onClick={() => void handleDeleteRoute(route.id)}
                        className="flex-1 rounded-md bg-red-50 px-2 py-1 text-[11px] font-semibold text-danger transition hover:bg-red-100 disabled:opacity-60"
                      >
                        حذف
                      </button>
                    </div>
                  </div>
                ))}
              </div>

              {selectedRoute ? (
                <div className="mt-3 rounded-xl border border-gray-200 bg-gray-50 p-2 text-xs text-navy">
                  <p className="font-semibold">تفاصيل المسار المختار: {selectedRoute.name}</p>
                  <p>عدد الإحداثيات: {selectedRoute.coordinates.length}</p>
                  <p>الحالة: {selectedRoute.is_active ? 'نشط' : 'غير نشط'}</p>
                </div>
              ) : null}
            </div>
          ) : null}

          {activeTab === 'reports' ? (
            <div className="rounded-2xl border border-white/40 bg-white/95 p-4 shadow-2xl backdrop-blur-md">
              <h2 className="mb-3 text-sm font-bold text-navy">إرسال التنبيهات</h2>

              <div className="mb-3 grid grid-cols-2 gap-2 text-xs">
                <StatCard label="DB" value={healthData?.database ?? '-'} />
                <StatCard label="Firebase" value={healthData?.firebase ?? '-'} />
                <StatCard label="FCM نشط" value={fcmStatusData?.summary.active ?? 0} />
                <StatCard label="FCM مفقود" value={fcmStatusData?.summary.missing ?? 0} />
              </div>

              <div className="mb-3 grid grid-cols-3 gap-2 text-xs">
                <button
                  type="button"
                  onClick={() => setAlertType('general')}
                  className={`rounded-lg px-2 py-2 font-semibold transition ${
                    alertType === 'general' ? 'bg-emerald text-white' : 'bg-gray-100 text-gray-700'
                  }`}
                >
                  عام
                </button>
                <button
                  type="button"
                  onClick={() => setAlertType('route')}
                  className={`rounded-lg px-2 py-2 font-semibold transition ${
                    alertType === 'route' ? 'bg-emerald text-white' : 'bg-gray-100 text-gray-700'
                  }`}
                >
                  تنبيه مسار
                </button>
                <button
                  type="button"
                  onClick={() => setAlertType('map')}
                  className={`rounded-lg px-2 py-2 font-semibold transition ${
                    alertType === 'map' ? 'bg-emerald text-white' : 'bg-gray-100 text-gray-700'
                  }`}
                >
                  تحديث خريطة
                </button>
              </div>

              {alertType === 'general' ? (
                <input
                  value={alertTitle}
                  onChange={(event) => setAlertTitle(event.target.value)}
                  placeholder="عنوان التنبيه"
                  className="mb-2 w-full rounded-lg border border-gray-300 px-2 py-1 text-xs outline-none focus:border-emerald"
                />
              ) : null}

              {(alertType === 'route' || alertType === 'map') ? (
                <select
                  value={alertRouteId}
                  onChange={(event) => setAlertRouteId(event.target.value)}
                  className="mb-2 w-full rounded-lg border border-gray-300 px-2 py-1 text-xs outline-none focus:border-emerald"
                >
                  <option value="">اختر مساراً (اختياري)</option>
                  {routes.map((route) => (
                    <option key={route.id} value={route.id}>
                      {route.name}
                    </option>
                  ))}
                </select>
              ) : null}

              <input
                value={alertDriverIdsText}
                onChange={(event) => setAlertDriverIdsText(event.target.value)}
                placeholder="استهداف سائقين محددين (IDs مفصولة بفاصلة) - اختياري"
                className="mb-2 w-full rounded-lg border border-gray-300 px-2 py-1 text-xs outline-none focus:border-emerald"
              />

              <textarea
                value={alertMessage}
                onChange={(event) => setAlertMessage(event.target.value)}
                placeholder="نص التنبيه"
                rows={4}
                className="mb-2 w-full rounded-lg border border-gray-300 px-2 py-1 text-xs outline-none focus:border-emerald"
              />

              {alertError ? <p className="mb-2 rounded bg-red-50 p-2 text-xs text-danger">{alertError}</p> : null}

              <button
                type="button"
                disabled={isAlertSending || !alertMessage.trim()}
                onClick={() => void handleSendAlert()}
                className="w-full rounded-lg bg-emerald px-3 py-2 text-xs font-bold text-white transition hover:bg-emerald/90 disabled:cursor-not-allowed disabled:opacity-60"
              >
                {isAlertSending ? 'جاري الإرسال...' : 'إرسال التنبيه'}
              </button>

              {alertResult ? (
                <div className="mt-3 grid grid-cols-3 gap-2 text-xs">
                  <StatCard label="إجمالي السائقين" value={alertResult.total_drivers} />
                  <StatCard label="تم الإرسال" value={alertResult.success_count} />
                  <StatCard label="فشل الإرسال" value={alertResult.failure_count} />
                </div>
              ) : null}

              <div className="mt-4 space-y-2">
                <p className="text-xs font-bold text-navy">حالة FCM حسب السائق</p>
                <div className="max-h-32 space-y-1 overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 p-2 text-[11px]">
                  {(fcmStatusData?.drivers ?? []).map((driver) => (
                    <div key={driver.driver_id} className="flex items-center justify-between rounded bg-white px-2 py-1">
                      <span className="font-semibold text-navy">{driver.driver_name}</span>
                      <span
                        className={`rounded px-2 py-0.5 ${
                          driver.token_status === 'active'
                            ? 'bg-emerald/10 text-emerald-700'
                            : driver.token_status === 'stale'
                              ? 'bg-amber-100 text-amber-700'
                              : 'bg-red-100 text-red-700'
                        }`}
                      >
                        {driver.token_status}
                      </span>
                    </div>
                  ))}
                </div>
              </div>

              <div className="mt-4 space-y-2">
                <div className="flex items-center justify-between">
                  <p className="text-xs font-bold text-navy">سجل الإرسال</p>
                  <button
                    type="button"
                    disabled={isLogsLoading}
                    onClick={() => void loadSupportPanels()}
                    className="rounded bg-gray-100 px-2 py-1 text-[11px] font-semibold text-navy hover:bg-gray-200 disabled:opacity-60"
                  >
                    تحديث السجل
                  </button>
                </div>
                <div className="max-h-40 space-y-1 overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 p-2 text-[11px]">
                  {notificationLogs.map((log) => (
                    <div key={log.id} className="rounded bg-white p-2">
                      <p className="font-semibold text-navy">
                        #{log.id} {log.type} • {log.success_count}/{log.total_drivers}
                      </p>
                      <p className="text-gray-600">{log.message}</p>
                      <button
                        type="button"
                        disabled={isLogsLoading}
                        onClick={() => void handleRetryLog(log.id)}
                        className="mt-1 rounded bg-blue-50 px-2 py-1 text-[10px] font-semibold text-blue-700 hover:bg-blue-100 disabled:opacity-60"
                      >
                        إعادة الإرسال
                      </button>
                    </div>
                  ))}
                  {notificationLogs.length === 0 ? <p className="text-gray-500">لا يوجد سجل حتى الآن.</p> : null}
                </div>
              </div>
            </div>
          ) : null}
        </div>

        <div className="absolute bottom-6 left-1/2 z-40 w-full max-w-2xl -translate-x-1/2 px-6">
          <div className="overflow-hidden rounded-3xl border border-white/10 bg-navy/80 shadow-2xl backdrop-blur-xl">
            <div className="flex items-center justify-between border-b border-white/10 px-6 py-3">
              <span className="flex items-center gap-2 text-sm font-bold text-emerald">
                <div className="h-2 w-2 animate-pulse rounded-full bg-emerald" />
                تحديثات مباشرة
              </span>
              <span className="text-xs text-white/40">آخر تحديث: الآن</span>
            </div>
            <div className="relative h-24 overflow-hidden">
              <div className="pointer-events-none absolute inset-0 z-10 bg-gradient-to-b from-navy/0 via-transparent to-navy/0" />
              <div className="space-y-3 p-4">
                <AnimatePresence mode="popLayout">
                  {notifications.slice(0, 3).map((note) => (
                    <motion.div
                      key={note}
                      initial={{opacity: 0, y: 20}}
                      animate={{opacity: 1, y: 0}}
                      exit={{opacity: 0, y: -20}}
                      transition={{duration: 0.5}}
                      className="flex items-center gap-3 text-white/90"
                    >
                      <div className="h-1.5 w-1.5 rounded-full bg-emerald/50" />
                      <p className="text-sm font-medium">{note}</p>
                    </motion.div>
                  ))}
                </AnimatePresence>
              </div>
            </div>
          </div>
        </div>

        <div className="absolute bottom-6 right-6 z-40 flex flex-col gap-2">
          <button type="button" className="rounded-xl bg-white p-3 text-navy shadow-lg transition-colors hover:bg-gray-50">
            <Plus className="h-5 w-5" />
          </button>
          <button
            type="button"
            className="rounded-xl border-t border-gray-100 bg-white p-3 text-navy shadow-lg transition-colors hover:bg-gray-50"
          >
            <Minus className="h-5 w-5" />
          </button>
        </div>
      </main>
    </div>
  );
}

function DriverWebApp() {
  const DRIVER_SESSION_KEY = 'maps_driver_session';
  const [session, setSession] = useState<SessionState | null>(null);
  const [isBootstrapping, setIsBootstrapping] = useState(true);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [authError, setAuthError] = useState('');
  const [isTokenLoading, setIsTokenLoading] = useState(false);
  const [tokenStatusMessage, setTokenStatusMessage] = useState('');
  const [tokenError, setTokenError] = useState('');
  const [webFcmToken, setWebFcmToken] = useState('');
  const [notifications, setNotifications] = useState<string[]>([]);
  const [activeRouteName, setActiveRouteName] = useState('');

  useEffect(() => {
    const raw = localStorage.getItem(DRIVER_SESSION_KEY);
    if (!raw) {
      setIsBootstrapping(false);
      return;
    }

    try {
      const parsed = JSON.parse(raw) as SessionState;
      fetchProfile(parsed.token)
        .then((user) => {
          if (user.role !== 'driver') {
            throw new Error('Only driver accounts are allowed on this page.');
          }
          const nextSession = {token: parsed.token, user};
          setSession(nextSession);
          localStorage.setItem(DRIVER_SESSION_KEY, JSON.stringify(nextSession));
        })
        .catch(() => {
          localStorage.removeItem(DRIVER_SESSION_KEY);
        })
        .finally(() => {
          setIsBootstrapping(false);
        });
    } catch {
      localStorage.removeItem(DRIVER_SESSION_KEY);
      setIsBootstrapping(false);
    }
  }, []);

  useEffect(() => {
    let unsubscribe: (() => void) | null = null;

    void subscribeToForegroundMessages((payload) => {
      const title = payload.notification?.title ?? 'New notification';
      const body = payload.notification?.body ?? '';
      const entry = body ? `${title}: ${body}` : title;
      setNotifications((previous) => [entry, ...previous].slice(0, 20));
    })
      .then((off) => {
        unsubscribe = off;
      })
      .catch(() => {
        // Browser/environment may not support messaging in all cases.
      });

    return () => {
      if (unsubscribe) {
        unsubscribe();
      }
    };
  }, []);

  useEffect(() => {
    if (!session?.token) {
      return;
    }

    fetchActiveRoute(session.token)
      .then((route) => {
        setActiveRouteName(route?.name ?? 'No active route currently');
      })
      .catch(() => {
        setActiveRouteName('Unable to load active route');
      });
  }, [session?.token]);

  async function handleLogin(event: FormEvent<HTMLFormElement>): Promise<void> {
    event.preventDefault();
    setAuthError('');
    setIsSubmitting(true);

    const formData = new FormData(event.currentTarget);
    const email = String(formData.get('email') ?? '').trim();
    const password = String(formData.get('password') ?? '');

    try {
      const auth = await loginUser(email, password, 'driver-web');
      if (auth.user.role !== 'driver') {
        throw new Error('This page is for driver accounts only.');
      }

      const nextSession = {token: auth.token, user: auth.user};
      setSession(nextSession);
      localStorage.setItem(DRIVER_SESSION_KEY, JSON.stringify(nextSession));
    } catch (error) {
      setAuthError(error instanceof Error ? error.message : 'Login failed.');
    } finally {
      setIsSubmitting(false);
    }
  }

  async function handleLogout(): Promise<void> {
    if (session?.token) {
      try {
        await logout(session.token);
      } catch {
        // Keep logout resilient locally.
      }
    }

    localStorage.removeItem(DRIVER_SESSION_KEY);
    setSession(null);
    setTokenStatusMessage('');
    setTokenError('');
    setWebFcmToken('');
    setNotifications([]);
  }

  async function handleActivateNotifications(): Promise<void> {
    if (!session?.token) {
      return;
    }

    setIsTokenLoading(true);
    setTokenError('');
    setTokenStatusMessage('');

    try {
      const tokenValue = await getWebFcmToken();
      await updateFcmToken(session.token, tokenValue);
      setWebFcmToken(tokenValue);
      setTokenStatusMessage('Notifications are enabled for this driver device.');
    } catch (error) {
      setTokenError(error instanceof Error ? error.message : 'Failed to activate notifications.');
    } finally {
      setIsTokenLoading(false);
    }
  }

  if (isBootstrapping) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-gray-100 text-navy">
        <p className="text-lg font-semibold">Checking driver session...</p>
      </div>
    );
  }

  if (!session) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-gray-100 p-6">
        <form onSubmit={handleLogin} className="w-full max-w-md space-y-4 rounded-2xl border border-gray-200 bg-white p-6 shadow-xl">
          <div className="space-y-1">
            <h1 className="text-2xl font-bold text-navy">Driver Web Test</h1>
            <p className="text-sm text-gray-500">Login as driver to receive FCM notifications.</p>
          </div>

          <label className="block space-y-1">
            <span className="text-sm font-semibold text-gray-700">Email</span>
            <input
              name="email"
              type="email"
              defaultValue="driver1@example.com"
              required
              autoComplete="email"
              className="w-full rounded-xl border border-gray-300 px-3 py-2 outline-none transition focus:border-emerald"
            />
          </label>

          <label className="block space-y-1">
            <span className="text-sm font-semibold text-gray-700">Password</span>
            <input
              name="password"
              type="password"
              defaultValue="password"
              required
              autoComplete="current-password"
              className="w-full rounded-xl border border-gray-300 px-3 py-2 outline-none transition focus:border-emerald"
            />
          </label>

          {authError ? <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-danger">{authError}</p> : null}

          <button
            type="submit"
            disabled={isSubmitting}
            className="w-full rounded-xl bg-emerald px-4 py-2 font-bold text-white transition hover:bg-emerald/90 disabled:cursor-not-allowed disabled:opacity-60"
          >
            {isSubmitting ? 'Logging in...' : 'Login as Driver'}
          </button>
        </form>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-gray-100 p-6">
      <div className="mx-auto w-full max-w-3xl space-y-4">
        <div className="rounded-2xl border border-gray-200 bg-white p-5 shadow">
          <div className="mb-3 flex items-center justify-between">
            <div>
              <h1 className="text-2xl font-bold text-navy">Driver Web Test</h1>
              <p className="text-sm text-gray-500">
                Logged in as {session.user.name} ({session.user.email})
              </p>
            </div>
            <button
              type="button"
              onClick={() => void handleLogout()}
              className="rounded-lg bg-gray-100 px-3 py-2 text-sm font-semibold text-navy transition hover:bg-gray-200"
            >
              Logout
            </button>
          </div>

          <div className="rounded-lg border border-emerald/20 bg-emerald/5 px-3 py-2 text-sm text-navy">
            Active route: <span className="font-semibold">{activeRouteName || 'Loading...'}</span>
          </div>
        </div>

        <div className="rounded-2xl border border-gray-200 bg-white p-5 shadow">
          <h2 className="mb-3 text-lg font-bold text-navy">Device Notifications</h2>
          <button
            type="button"
            onClick={() => void handleActivateNotifications()}
            disabled={isTokenLoading}
            className="rounded-xl bg-emerald px-4 py-2 text-sm font-bold text-white transition hover:bg-emerald/90 disabled:cursor-not-allowed disabled:opacity-60"
          >
            {isTokenLoading ? 'Activating...' : 'Activate & Save FCM Token'}
          </button>

          {tokenStatusMessage ? <p className="mt-3 rounded bg-emerald/10 p-2 text-sm font-semibold text-emerald-700">{tokenStatusMessage}</p> : null}
          {tokenError ? <p className="mt-3 rounded bg-red-50 p-2 text-sm font-medium text-danger">{tokenError}</p> : null}

          <textarea
            value={webFcmToken}
            onChange={(event) => setWebFcmToken(event.target.value)}
            rows={3}
            placeholder="Saved FCM token will appear here"
            className="mt-3 w-full rounded-lg border border-gray-300 px-3 py-2 text-xs outline-none focus:border-emerald"
          />
        </div>

        <div className="rounded-2xl border border-gray-200 bg-white p-5 shadow">
          <h2 className="mb-3 text-lg font-bold text-navy">Live Notifications (Foreground)</h2>
          <div className="max-h-80 space-y-2 overflow-y-auto rounded-lg border border-gray-100 bg-gray-50 p-3">
            {notifications.length === 0 ? (
              <p className="text-sm text-gray-500">No notifications received yet.</p>
            ) : (
              notifications.map((note, index) => (
                <div key={`${note}-${index}`} className="rounded-md border border-emerald/20 bg-white p-2 text-sm text-navy">
                  {note}
                </div>
              ))
            )}
          </div>
        </div>
      </div>
    </div>
  );
}

function ToolbarButton({icon: Icon, label, color, bgColor}: ToolbarButtonProps) {
  return (
    <button type="button" className="group flex w-full items-center gap-3 rounded-xl p-3 text-right transition-all hover:bg-gray-100">
      <div className={`${bgColor} ${color} rounded-lg p-2 transition-transform group-hover:scale-110`}>
        <Icon className="h-5 w-5" />
      </div>
      <span className="whitespace-nowrap text-sm font-semibold text-navy">{label}</span>
    </button>
  );
}

function MapFocusController({
  focus,
  fallbackCenter,
}: {
  focus: MapFocusState;
  fallbackCenter: LatLngExpression;
}) {
  const map = useMap();

  useEffect(() => {
    if (focus?.type === 'route') {
      map.fitBounds(focus.bounds, {
        padding: [36, 36],
        maxZoom: 15,
      });
      return;
    }

    if (focus?.type === 'driver') {
      map.flyTo(focus.center, 15, {duration: 0.8});
      return;
    }

    map.flyTo(fallbackCenter, map.getZoom(), {duration: 0.6});
  }, [map, focus, fallbackCenter]);

  return null;
}

function StatCard({label, value}: {label: string; value: string | number}) {
  return (
    <div className="rounded-lg border border-gray-200 bg-white p-2 text-right">
      <p className="text-[11px] text-gray-500">{label}</p>
      <p className="text-sm font-bold text-navy">{value}</p>
    </div>
  );
}
