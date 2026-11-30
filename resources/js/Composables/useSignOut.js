import { router } from '@inertiajs/vue3';
import { greetingName, useSplash } from './useSplash';

const LOGOUT_PATH = '/logout';

/** A short hold so the "Signing Out" message can be read before leaving. */
const HOLD_MS = 700;

let signingOut = false;

/**
 * While signing out, no other visit may start. A background refresh (the
 * bell finding something new, "Needs your attention", the mini calendar)
 * would otherwise cancel the logout request: the splash would lift on the
 * dashboard for a moment before the server's redirect to the login page
 * arrived.
 */
router.on('before', (event) => {
    if (signingOut && new URL(event.detail.visit.url, window.location.origin).pathname !== LOGOUT_PATH) {
        return false;
    }
});

/**
 * Signs out the one way everywhere: the "Signing Out" splash, then the
 * logout request, with the splash kept up until the login page has
 * rendered underneath it.
 */
export function useSignOut() {
    const { show, hide } = useSplash();

    const signOut = (user) => {
        if (signingOut) {
            return;
        }

        signingOut = true;
        show({
            title: 'Signing Out',
            subtitle: 'See you soon, {name}',
            name: greetingName(user),
            note: 'Redirecting to the login page…',
        });

        window.setTimeout(() => {
            let reachedLogin = false;

            router.post(
                LOGOUT_PATH,
                {},
                {
                    onSuccess: () => {
                        reachedLogin = true;
                        hide(500);
                    },
                    onFinish: () => {
                        signingOut = false;

                        // Cancelled or failed (an expired page, the network):
                        // load the login page the plain way, splash still up,
                        // rather than uncover the page being left.
                        if (!reachedLogin) {
                            window.location.assign('/login');
                        }
                    },
                },
            );
        }, HOLD_MS);
    };

    return { signOut };
}
