import { Form, Head, Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

function EyeIcon({ open }: { open: boolean }) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.8"
            strokeLinecap="round"
            strokeLinejoin="round"
            width="20"
            height="20"
        >
            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" />
            <circle cx="12" cy="12" r="3" />
            {!open && <path d="M4 4l16 16" />}
        </svg>
    );
}

export default function Login({ status, canResetPassword }: Props) {
    const [showPw, setShowPw] = useState(false);
    const emailRef = useRef<HTMLInputElement>(null);
    const pwRef = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Log in" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-0"
            >
                {({ processing, errors }) => (
                    <>
                        {/* Email field */}
                        <div className="relative mb-5">
                            <input
                                ref={emailRef}
                                id="email"
                                type="email"
                                name="email"
                                placeholder=" "
                                autoComplete="username"
                                inputMode="email"
                                autoFocus
                                tabIndex={1}
                                className="peer w-full border-0 border-b-2 bg-[#f5f9f6] pb-1.5 pt-6 text-base text-[#12241c] outline-none transition-colors placeholder-shown:border-[#c9d6ce] focus:border-[#0f6b4b] [&:-webkit-autofill]:![background-color:#f5f9f6] [&:-webkit-autofill]:![-webkit-text-fill-color:#12241c] [&:-webkit-autofill]:[transition:background-color_9999s_ease]" 
                                style={{ borderColor: errors.email ? '#b3261e' : undefined }}
                            />
                            <label
                                htmlFor="email"
                                className="pointer-events-none absolute left-0 top-[17px] text-base text-[#5f7468] transition-all peer-focus:top-1.5 peer-focus:text-xs peer-focus:font-semibold peer-focus:text-[#0f6b4b] peer-not-placeholder-shown:top-1.5 peer-not-placeholder-shown:text-xs peer-not-placeholder-shown:font-semibold"
                                style={{ color: errors.email ? '#b3261e' : undefined }}
                            >
                                Email address
                            </label>
                            {errors.email && (
                                <p className="mt-1 text-xs" style={{ color: '#b3261e' }}>
                                    {errors.email}
                                </p>
                            )}
                        </div>

                        {/* Password field */}
                        <div className="relative mb-1">
                            <input
                                ref={pwRef}
                                id="password"
                                type={showPw ? 'text' : 'password'}
                                name="password"
                                placeholder=" "
                                autoComplete="current-password"
                                tabIndex={2}
                                className="peer w-full border-0 border-b-2 bg-[#f5f9f6] pb-1.5 pt-6 pr-10 text-base text-[#12241c] outline-none transition-colors placeholder-shown:border-[#c9d6ce] focus:border-[#0f6b4b] [&:-webkit-autofill]:![background-color:#f5f9f6] [&:-webkit-autofill]:![-webkit-text-fill-color:#12241c] [&:-webkit-autofill]:[transition:background-color_9999s_ease]" 
                                style={{ borderColor: errors.password ? '#b3261e' : undefined }}
                            />
                            <label
                                htmlFor="password"
                                className="pointer-events-none absolute left-0 top-[17px] text-base text-[#5f7468] transition-all peer-focus:top-1.5 peer-focus:text-xs peer-focus:font-semibold peer-focus:text-[#0f6b4b] peer-not-placeholder-shown:top-1.5 peer-not-placeholder-shown:text-xs peer-not-placeholder-shown:font-semibold"
                                style={{ color: errors.password ? '#b3261e' : undefined }}
                            >
                                Password
                            </label>
                            <button
                                type="button"
                                aria-label={showPw ? 'Hide password' : 'Show password'}
                                aria-pressed={showPw}
                                tabIndex={-1}
                                onClick={() => setShowPw((v) => !v)}
                                className="absolute right-0 top-3 grid h-9 w-9 place-items-center rounded-lg border-0 bg-transparent text-[#5f7468] hover:text-[#12241c]"
                            >
                                <EyeIcon open={showPw} />
                            </button>
                            {errors.password && (
                                <p className="mt-1 text-xs" style={{ color: '#b3261e' }}>
                                    {errors.password}
                                </p>
                            )}
                        </div>

                        {/* Remember me + Forgot password */}
                        <div className="mb-6 mt-4 flex items-center justify-between gap-2 text-sm">
                            <label className="flex cursor-pointer items-center gap-2 text-[#5f7468]">
                                <input
                                    type="checkbox"
                                    id="remember"
                                    name="remember"
                                    tabIndex={3}
                                    className="h-[17px] w-[17px] accent-[#0f6b4b]"
                                />
                                Remember me
                            </label>
                            {canResetPassword && (
                                <Link
                                    href={request()}
                                    tabIndex={5}
                                    className="font-semibold text-[#0f6b4b] no-underline hover:underline"
                                >
                                    Forgot password?
                                </Link>
                            )}
                        </div>

                        {/* Submit button */}
                        <button
                            type="submit"
                            tabIndex={4}
                            disabled={processing}
                            className="flex h-[54px] w-full cursor-pointer items-center justify-center gap-2.5 rounded-full border-0 text-base font-bold text-white transition-[filter,transform] hover:brightness-110 active:scale-[.99] disabled:cursor-progress disabled:opacity-85"
                            style={{
                                background: 'linear-gradient(180deg, #0f6b4b, #0a5239)',
                                boxShadow: '0 10px 22px -10px #0f6b4b',
                            }}
                        >
                            {processing && <Spinner />}
                            {processing ? 'Logging in…' : 'Log in'}
                        </button>

                        {/* Sign up link */}
                        <p className="mt-5 text-center text-sm text-[#5f7468]">
                            New here?{' '}
                            <Link
                                href={register()}
                                className="font-semibold text-[#0f6b4b] no-underline hover:underline"
                            >
                                Create an account
                            </Link>
                        </p>
                    </>
                )}
            </Form>

            {status && (
                <div className="mt-3 rounded-xl bg-[#e1f1e8] px-3 py-2.5 text-center text-sm">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Log in',
    description: 'Use your school account to continue.',
};
