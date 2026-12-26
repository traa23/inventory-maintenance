import { useSyncExternalStore } from "react";

/** State kecil di luar React, supaya bisa diubah dari fungsi biasa. */
export function createStore(initialValue) {
    let value = initialValue;
    const listeners = new Set();
    const subscribe = (listener) => {
        listeners.add(listener);

        return () => listeners.delete(listener);
    };

    return {
        get: () => value,
        set: (next) => {
            value = next;
            listeners.forEach((listener) => listener());
        },
        use: () => useSyncExternalStore(subscribe, () => value),
    };
}
