/* eslint-disable no-undef */
importScripts('https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js');

firebase.initializeApp({
  apiKey: 'AIzaSyD2qrJ1YeYmjqs2gNGpL-3OXflUJyie-mM',
  authDomain: 'makkah-bf34a.firebaseapp.com',
  projectId: 'makkah-bf34a',
  storageBucket: 'makkah-bf34a.firebasestorage.app',
  messagingSenderId: '876062020091',
  appId: '1:876062020091:web:c40fa00525da0f0df07b5e',
  measurementId: 'G-83KM9LK6B3',
});

const messaging = firebase.messaging();

messaging.onBackgroundMessage(function (payload) {
  const title = payload.notification?.title ?? 'تنبيه';
  const options = {
    body: payload.notification?.body ?? '',
    icon: '/favicon.ico',
  };

  self.registration.showNotification(title, options);
});
