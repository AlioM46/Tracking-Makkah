import {initializeApp, getApps} from 'firebase/app';
import {getMessaging, getToken, isSupported, onMessage, type MessagePayload} from 'firebase/messaging';

const firebaseConfig = {
  apiKey: 'AIzaSyD2qrJ1YeYmjqs2gNGpL-3OXflUJyie-mM',
  authDomain: 'makkah-bf34a.firebaseapp.com',
  projectId: 'makkah-bf34a',
  storageBucket: 'makkah-bf34a.firebasestorage.app',
  messagingSenderId: '876062020091',
  appId: '1:876062020091:web:c40fa00525da0f0df07b5e',
  measurementId: 'G-83KM9LK6B3',
};

export const WEB_VAPID_PUBLIC_KEY =
  'BICI6MOwLV40XW-8M4yvOiLhpLf4gKtnCl8VHpLvBOEQtv_LzOoaDYXah3rnPWq61evy5SppRr_MhdNxULZeHY0';

function getFirebaseApp() {
  if (!getApps().length) {
    return initializeApp(firebaseConfig);
  }

  return getApps()[0];
}

async function getMessagingClient() {
  const supported = await isSupported();

  if (!supported) {
    throw new Error('المتصفح الحالي لا يدعم Firebase Messaging.');
  }

  return getMessaging(getFirebaseApp());
}

async function ensureMessagingServiceWorker() {
  if (!('serviceWorker' in navigator)) {
    throw new Error('Service Worker غير مدعوم في هذا المتصفح.');
  }

  return navigator.serviceWorker.register('/firebase-messaging-sw.js');
}

export async function getWebFcmToken(): Promise<string> {
  const messaging = await getMessagingClient();

  const permission = await Notification.requestPermission();

  if (permission !== 'granted') {
    throw new Error('يجب السماح بالإشعارات للحصول على FCM token.');
  }

  const registration = await ensureMessagingServiceWorker();

  const token = await getToken(messaging, {
    vapidKey: WEB_VAPID_PUBLIC_KEY,
    serviceWorkerRegistration: registration,
  });

  if (!token) {
    throw new Error('فشل إنشاء Web FCM token.');
  }

  return token;
}

export async function subscribeToForegroundMessages(
  onNotification: (payload: MessagePayload) => void,
): Promise<() => void> {
  const messaging = await getMessagingClient();
  return onMessage(messaging, onNotification);
}
