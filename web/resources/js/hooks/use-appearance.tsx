/**
 * The app has one light theme. This clears anything an older version or the
 * device's dark setting left on the page, so native controls stay light too.
 */
export function initializeTheme(): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.classList.remove('dark');
    document.documentElement.style.colorScheme = 'light';
}
