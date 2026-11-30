import { onBeforeUnmount } from 'vue';

const HOLD_MS = 450;
const MOVE_TOLERANCE = 10;
const CLICK_WAIT_MS = 80;

/**
 * Tells a long press on a touch screen from a tap. The handlers go on the
 * pressed element, and its click handler asks `claim` first: a click that
 * ends a long press is claimed and reported as one. Where no click
 * follows, the press is reported shortly after the finger lifts.
 */
export function useLongPress(onLongPress: () => void) {
    let timer: number | undefined;
    let origin: { x: number; y: number } | null = null;
    let fired = false;

    function cancel(): void {
        window.clearTimeout(timer);
        origin = null;
    }

    function down(event: PointerEvent): void {
        if (event.pointerType === 'mouse') {
            return;
        }

        cancel();
        fired = false;
        origin = { x: event.clientX, y: event.clientY };
        timer = window.setTimeout(() => (fired = true), HOLD_MS);
    }

    function move(event: PointerEvent): void {
        if (origin && Math.hypot(event.clientX - origin.x, event.clientY - origin.y) > MOVE_TOLERANCE) {
            cancel();
        }
    }

    function claim(): boolean {
        if (!fired) {
            return false;
        }

        cancel();
        fired = false;
        onLongPress();

        return true;
    }

    function up(): void {
        cancel();

        if (fired) {
            timer = window.setTimeout(claim, CLICK_WAIT_MS);
        }
    }

    onBeforeUnmount(cancel);

    return {
        handlers: { pointerdown: down, pointermove: move, pointerup: up, pointercancel: cancel },
        claim,
    };
}
