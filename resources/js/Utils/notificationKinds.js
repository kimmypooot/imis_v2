/**
 * The icon for each kind of bell notification (App\Support\Notifications\
 * NotificationPreferences::KINDS), so the bell and the Notifications page
 * scan by shape the same way.
 */
const icons = {
    leave: 'calendar',
    hr: 'users',
    plantilla: 'grid',
    feedback: 'chat',
    feedback_received: 'chat',
    activities: 'megaphone',
    executive: 'chartBar',
};

export const notificationIcon = (kind) => icons[kind] ?? 'bell';
