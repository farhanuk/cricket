export default function PublicStumpsMark({
    className,
}: {
    className?: string;
}) {
    return (
        <svg
            className={className}
            viewBox="0 0 32 32"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden
        >
            <rect
                className="bail"
                x="6.2"
                y="5.2"
                width="8"
                height="2"
                rx="1"
            />
            <rect
                className="bail"
                x="17.8"
                y="5.2"
                width="8"
                height="2"
                rx="1"
            />
            <rect
                x="7"
                y="7.6"
                width="2.6"
                height="18"
                rx="1.3"
                fill="currentColor"
            />
            <rect
                x="14.7"
                y="7.6"
                width="2.6"
                height="18"
                rx="1.3"
                fill="currentColor"
            />
            <rect
                x="22.4"
                y="7.6"
                width="2.6"
                height="18"
                rx="1.3"
                fill="currentColor"
            />
        </svg>
    );
}
