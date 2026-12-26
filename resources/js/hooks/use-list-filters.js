import { useEffect, useRef, useState } from "react";
import { router } from "@inertiajs/react";

/** Filter sebuah daftar: tersimpan di alamat halaman dan diterapkan sesaat setelah berhenti mengetik. */
export function useListFilters(url, initial) {
    const [values, setValues] = useState(initial);
    const isMounted = useRef(false);

    useEffect(() => {
        if (!isMounted.current) {
            isMounted.current = true;
            return;
        }

        const timer = setTimeout(() => {
            router.get(url, activeFilters(values), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 350);

        return () => clearTimeout(timer);
    }, [values]);

    const update = (changes) => setValues((current) => ({ ...current, ...changes }));

    return [values, update];
}

const activeFilters = (values) =>
    Object.fromEntries(
        Object.entries(values)
            .map(([key, value]) => [key, value.trim()])
            .filter(([, value]) => value),
    );

/** Alamat ekspor yang isinya sama dengan daftar yang sedang tampil. */
export function withFilters(url, values) {
    const query = new URLSearchParams(activeFilters(values)).toString();

    return query ? `${url}?${query}` : url;
}
