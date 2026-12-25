/** A row of the mihrab arches of the sign-in page and the website, behind a dark card. */
export function Arches() {
    return (
        <div
            aria-hidden="true"
            className="pointer-events-none absolute inset-y-0 end-0 -z-10 flex max-w-full justify-end overflow-hidden opacity-15"
        >
            {[0, 1, 2, 3, 4, 5].map((arch) => (
                <svg
                    key={arch}
                    viewBox="50 0 300 300"
                    className="aspect-square h-full shrink-0"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="5"
                >
                    {[0, 36, 72].map((inset) => (
                        <path
                            key={inset}
                            d={`M${60 + inset} 300V${190 + inset / 2}C${60 + inset} ${110 + inset} ${150 + inset / 2} ${90 + inset} 200 ${30 + inset}C${250 - inset / 2} ${90 + inset} ${340 - inset} ${110 + inset} ${340 - inset} ${190 + inset / 2}V300`}
                        />
                    ))}
                </svg>
            ))}
        </div>
    );
}
