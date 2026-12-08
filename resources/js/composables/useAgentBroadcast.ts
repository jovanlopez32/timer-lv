import { useBroadcastChannel } from '@vueuse/core';
import { watch } from 'vue';

export type AgentBroadcastMessage =
    | { type: 'timer-changed' }
    | { type: 'tasks-changed' }
    | { type: 'timer-completed'; hours: number; seconds: number };

/**
 * The timer page, the floating timer window and the floating checklist are
 * separate documents that each hold their own Inertia props, so a change in
 * one stays invisible to the others until they reload. Every window of an
 * agent shares this same-origin channel (BroadcastChannel works on plain
 * http) and pulls fresh props for whatever the incoming event touches.
 *
 * The sender's own context never receives its messages, so each incoming
 * event reliably means "another window changed something".
 *
 * @param slug the agent the windows belong to, so two agents never
 *             cross-talk
 * @param onMessage reacts to changes made in other windows; omit it for
 *                  windows that only announce their own changes
 */
export const useAgentBroadcast = (
    slug: string,
    onMessage?: (message: AgentBroadcastMessage) => void,
) => {
    const { isSupported, post, data } = useBroadcastChannel<
        AgentBroadcastMessage | undefined,
        AgentBroadcastMessage
    >({ name: `timer-lv-agent-${slug}` });

    if (onMessage) {
        watch(data, (message) => {
            if (message) {
                onMessage(message);
            }
        });
    }

    const broadcast = (message: AgentBroadcastMessage) => {
        if (isSupported.value) {
            post(message);
        }
    };

    return { broadcast };
};
