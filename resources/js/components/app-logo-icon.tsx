import type { SVGAttributes } from 'react';

/**
 * A neutral placeholder mark (three stacked coins) until the product has a name and a logo.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 40 40"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <ellipse cx="20" cy="10" rx="14" ry="5" />
            <path d="M6 15.5c0 2.8 6.3 5 14 5s14-2.2 14-5V20c0 2.8-6.3 5-14 5S6 22.8 6 20v-4.5Z" />
            <path d="M6 25.5c0 2.8 6.3 5 14 5s14-2.2 14-5V30c0 2.8-6.3 5-14 5S6 32.8 6 30v-4.5Z" />
        </svg>
    );
}
