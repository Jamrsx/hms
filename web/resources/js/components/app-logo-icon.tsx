import type { SVGAttributes } from 'react';

/** The key-fob mark, drawn in the current text colour. Same shape as public/favicon.svg. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 32 32"
            fill="currentColor"
            xmlns="http://www.w3.org/2000/svg"
        >
            <g transform="rotate(40 16 16)">
                <path
                    fillRule="evenodd"
                    d="M16-.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11Zm0 2.8a2.7 2.7 0 1 1 0 5.4 2.7 2.7 0 0 1 0-5.4Z"
                />
                <path d="M13 10h6a4 4 0 0 1 4 4v9a7 7 0 0 1-14 0v-9a4 4 0 0 1 4-4Z" />
            </g>
        </svg>
    );
}
