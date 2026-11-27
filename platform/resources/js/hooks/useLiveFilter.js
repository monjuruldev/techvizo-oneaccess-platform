import { useCallback, useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

/**
 * Reusable live AJAX (Inertia XHR) filter hook:
 * - Instant filter on select/date/sort changes without full page reloads
 * - Debounced live filter while typing in search inputs
 * - Resets cleanly if the same page component navigates to a different endpoint (e.g. /employees <-> /users)
 * - Preserves state and scroll position cleanly
 */
export default function useLiveFilter(endpoint, initialFilters, { debounceMs = 280, onBeforeFilter } = {}) {
    const [values, setValues] = useState(initialFilters);
    const [isFiltering, setIsFiltering] = useState(false);
    const debounceRef = useRef(null);
    const prevEndpointRef = useRef(endpoint);
    const initialFiltersRef = useRef(initialFilters);
    initialFiltersRef.current = initialFilters;

    useEffect(() => {
        if (prevEndpointRef.current !== endpoint) {
            prevEndpointRef.current = endpoint;
            clearTimeout(debounceRef.current);
            setIsFiltering(false);
            setValues(initialFiltersRef.current);
        }
    }, [endpoint]);

    const dispatch = useCallback(
        (nextValues) => {
            if (onBeforeFilter) onBeforeFilter(nextValues);
            const params = Object.fromEntries(
                Object.entries(nextValues).filter(([, v]) => v !== '' && v !== null && v !== undefined)
            );
            setIsFiltering(true);
            router.get(endpoint, params, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => setIsFiltering(false),
            });
        },
        [endpoint, onBeforeFilter]
    );

    const updateInstant = useCallback(
        (patch) => {
            clearTimeout(debounceRef.current);
            setValues((prev) => {
                const next = { ...prev, ...patch };
                dispatch(next);
                return next;
            });
        },
        [dispatch]
    );

    const updateDebounced = useCallback(
        (patch) => {
            setValues((prev) => {
                const next = { ...prev, ...patch };
                clearTimeout(debounceRef.current);
                debounceRef.current = setTimeout(() => dispatch(next), debounceMs);
                return next;
            });
        },
        [dispatch, debounceMs]
    );

    const reset = useCallback(
        (defaults) => {
            clearTimeout(debounceRef.current);
            setValues(defaults);
            dispatch(defaults);
        },
        [dispatch]
    );

    useEffect(() => {
        return () => clearTimeout(debounceRef.current);
    }, []);

    return { values, setValues, isFiltering, updateInstant, updateDebounced, reset, dispatch };
}
