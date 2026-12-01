/** Native select, date field or textarea: 44px tall, ivory, with the 3:1 control border. */
export const fieldClass =
    'min-h-11 max-w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs aria-invalid:border-destructive';

/** Native file field, matching `fieldClass`. */
export const fileFieldClass = `${fieldClass} w-full min-w-0 file:mr-3 file:rounded file:border-0 file:bg-secondary file:px-2 file:py-1 file:text-sm file:font-medium`;

/** The card behind a form, table or list. Never nest one inside another. */
export const surfaceClass = 'rounded-[10px] border bg-card';

/** A form on its card, two columns from md up. Cells may shrink, so a long option never widens the page. */
export const formCardClass = `${surfaceClass} grid grid-cols-1 gap-4 p-5 md:grid-cols-2 [&>div]:grid-cols-1`;
