import { cn } from '@/lib/utils';

export function CricketBatIcon({ className }: { className?: string }) {
    return (
        <svg
            className={cn(
                'inline-block h-[1em] w-[1em] shrink-0 text-green-600 dark:text-green-500',
                className,
            )}
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 64 80"
            fill="currentColor"
            aria-hidden="true"
        >
            <path d="M44.55,15.65h0l3.8,3.8h0L60.25,7.55h0a.69.69,0,0,0,1,0l1.39-1.39a.69.69,0,0,0,0-1l-3.8-3.8a.69.69,0,0,0-1,0L56.45,2.77a.69.69,0,0,0,0,1h0Z" />
            <path d="M35.6,30.25l4.08,4.08,8.58-8.58-.89-.89a3.12,3.12,0,0,1-.63-3.52l-4.07-4.07a3.12,3.12,0,0,1-3.52-.63l-.89-.89-2.44,2.44Z" />
            <polygon points="33.65 20.35 31.15 22.85 30.98 32 36.49 37.51 38.17 35.83 33.45 31.11 33.65 20.35" />
            <path d="M28.83,32.87,29,25,1.17,52.83a24.23,24.23,0,0,0,4.3,5.7,24.23,24.23,0,0,0,5.7,4.3L35,39Z" />
        </svg>
    );
}

export function CricketBallIcon({ className }: { className?: string }) {
    return (
        <svg
            className={cn(
                'inline-block h-[1em] w-[1em] shrink-0 text-red-800 dark:text-red-700',
                className,
            )}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <circle cx="12" cy="12" r="9" fill="currentColor" stroke="none" />
            <path
                d="M7.5 4.2 A9 9 0 0 1 7.5 19.8"
                stroke="#fff"
                strokeWidth="1.2"
                fill="none"
            />
            <path
                d="M6.6 6.2 l1.3 .5 M6.1 8.4 l1.4 .3 M6 10.7 l1.4 .1 M6 13.3 l1.4 -.1 M6.1 15.6 l1.4 -.3 M6.6 17.8 l1.3 -.5"
                stroke="#fff"
                strokeWidth="0.9"
            />
        </svg>
    );
}
