import { getEcho } from '@/lib/echo';
import { onBeforeUnmount, ref, toValue, watch } from 'vue';

/**
 * Listen for changes to one post's thread (D02: live replies) and call
 * onChange (debounced) so the page refetches. Events are hints only; the
 * refetch goes through the normal Stream with its access rules.
 *
 * @returns {{ live: import('vue').Ref<boolean> }} live: the channel is subscribed
 */
export function useThreadLive(postId, onChange, { wait = 400 } = {}) {
    const live = ref(false);
    let channelName = null;
    let timer = null;

    const leave = () => {
        if (channelName) getEcho()?.leave(channelName);
        channelName = null;
        live.value = false;
    };

    watch(() => toValue(postId), (id) => {
        leave();
        const echo = getEcho();
        if (!echo || !id) return;
        channelName = `community.post.${id}`;
        echo.private(channelName)
            .subscribed(() => { live.value = true; })
            .error(() => { live.value = false; })
            .listen('.thread.updated', (event) => {
                clearTimeout(timer);
                timer = setTimeout(() => onChange(event), wait);
            });
    }, { immediate: true });

    onBeforeUnmount(() => { clearTimeout(timer); leave(); });

    return { live };
}
