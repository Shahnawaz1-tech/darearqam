import { Link } from '@inertiajs/react';
import type { AuthLayoutProps } from '@/types';
import { home } from '@/routes';
import { LanguageSwitcher } from '@/components/language-switcher';

export default function AuthSimpleLayout({
    children,
    title,
    description,
    wide = false,
}: AuthLayoutProps) {
    return (
        <div
            className="relative flex min-h-svh items-center justify-center overflow-x-hidden px-4 py-8"
            style={{
                background:
                    'radial-gradient(900px 500px at 50% -10%, #0d4a37, transparent 70%), #06231b',
            }}
        >
            {/* Geometric SVG background pattern */}
            <svg
                aria-hidden="true"
                className="pointer-events-none fixed inset-0 h-full w-full opacity-55"
                xmlns="http://www.w3.org/2000/svg"
            >
                <defs>
                    <pattern
                        id="auth-pattern"
                        width="80"
                        height="80"
                        patternUnits="userSpaceOnUse"
                    >
                        <g
                            fill="none"
                            stroke="#c9993a"
                            strokeOpacity="0.16"
                            strokeWidth="1.2"
                        >
                            <rect x="18" y="18" width="44" height="44" />
                            <rect
                                x="18"
                                y="18"
                                width="44"
                                height="44"
                                transform="rotate(45 40 40)"
                            />
                            <circle cx="40" cy="40" r="7" />
                        </g>
                    </pattern>
                </defs>
                <rect width="100%" height="100%" fill="url(#auth-pattern)" />
            </svg>

            <div className="absolute end-4 top-4 z-10">
                <LanguageSwitcher />
            </div>

            {/* Arch card */}
            <div
                className={`relative z-10 w-full ${wide ? 'max-w-[430px]' : 'max-w-[400px]'}`}
                style={{
                    background: '#f5f9f6',
                    borderRadius: '200px 200px 24px 24px',
                    padding: wide ? '56px 36px 30px' : '56px 36px 30px',
                    boxShadow:
                        '0 0 0 2px #c9993a, 0 0 0 9px #06231b, 0 0 0 10.5px color-mix(in srgb, #c9993a 60%, transparent), 0 40px 80px -20px rgba(0,0,0,.6)',
                }}
            >
                {/* Crest + Arabic header */}
                <div className="mb-6 text-center">
                    <Link
                        href={home()}
                        aria-label="Dar-e-Arqam Gurguri home"
                        className="inline-flex flex-col items-center gap-1 no-underline"
                    >
                        <div
                            className="mb-1 grid place-items-center rounded-full"
                            style={{
                                width: 60,
                                height: 60,
                                background:
                                    'radial-gradient(circle at 30% 25%, #f0d589, #c9993a)',
                            }}
                        >
                            <svg viewBox="0 0 40 40" width="32" height="32">
                                <path
                                    fill="#06231b"
                                    d="M20 3l4.2 8.3 9.3-1.2-1.2 9.3L40 20l-7.7.9 1.2 9.3-9.3-1.2L20 37l-4.2-7.9-9.3 1.2 1.2-9.3L0 20l7.7-.9-1.2-9.3 9.3 1.2z"
                                />
                                <circle cx="20" cy="20" r="6" fill="#f0d589" />
                            </svg>
                        </div>
                        <div
                            lang="ar"
                            dir="rtl"
                            style={{
                                fontFamily: 'Amiri, "Noto Naskh Arabic", serif',
                                fontSize: 42,
                                lineHeight: 1.3,
                                color: '#0f6b4b',
                            }}
                        >
                            دار الأرقم
                        </div>
                        <div
                            style={{
                                fontSize: 13,
                                fontWeight: 600,
                                color: '#5f7468',
                                letterSpacing: '0.04em',
                            }}
                        >
                            Madrasa Dar-e-Arqam, Gurguri
                        </div>
                    </Link>
                </div>

                <h1
                    className="text-center font-bold"
                    style={{ fontSize: 22, margin: '0 0 4px', color: '#12241c' }}
                >
                    {title}
                </h1>
                <p
                    className="text-center"
                    style={{ fontSize: 14, color: '#5f7468', margin: '0 0 24px' }}
                >
                    {description}
                </p>

                {children}

                <p
                    className="mt-4 border-t pt-3 text-center"
                    style={{
                        fontSize: 12,
                        color: '#5f7468',
                        borderColor: '#c9d6ce',
                    }}
                >
                    © {new Date().getFullYear()} Madrasa Dar-e-Arqam
                </p>
            </div>

            {/* Google Fonts for Amiri */}
            <link
                rel="preconnect"
                href="https://fonts.googleapis.com"
            />
            <link
                rel="preconnect"
                href="https://fonts.gstatic.com"
                crossOrigin=""
            />
            <link
                href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&display=swap"
                rel="stylesheet"
            />
        </div>
    );
}
