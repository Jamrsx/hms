import { Link } from '@inertiajs/react';
import { buttonVariants } from '@/components/ui/button';

export type Paginated<T> = {
    data: T[];
    last_page: number;
    links: { url: string | null; label: string; active: boolean }[];
};

/** Links between a list's pages. Nothing when everything fits on one page. */
export function PageLinks({
    pages,
}: {
    pages: Pick<Paginated<unknown>, 'last_page' | 'links'>;
}) {
    if (pages.last_page <= 1) {
        return null;
    }

    return (
        <nav className="mt-4 flex flex-wrap gap-2" aria-label="Pages">
            {pages.links
                .filter((link) => link.url !== null)
                .map((link) => (
                    <Link
                        key={link.label}
                        href={link.url as string}
                        preserveScroll
                        aria-current={link.active ? 'page' : undefined}
                        className={buttonVariants({
                            variant: link.active ? 'default' : 'outline',
                            className: 'min-w-11',
                        })}
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ))}
        </nav>
    );
}
