import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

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

function FloatingField({
    id,
    name,
    label,
    type = 'text',
    autoComplete,
    inputMode,
    maxLength,
    required,
    error,
    tabIndex,
    rightSlot,
}: {
    id: string;
    name: string;
    label: string;
    type?: string;
    autoComplete?: string;
    inputMode?: React.HTMLAttributes<HTMLInputElement>['inputMode'];
    maxLength?: number;
    required?: boolean;
    error?: string;
    tabIndex?: number;
    rightSlot?: React.ReactNode;
}) {
    return (
        <div className="relative mb-5">
            <input
                id={id}
                type={type}
                name={name}
                placeholder=" "
                autoComplete={autoComplete}
                inputMode={inputMode}
                maxLength={maxLength}
                required={required}
                tabIndex={tabIndex}
                className="peer w-full border-0 border-b-2 bg-[#f5f9f6] pb-1.5 pt-6 text-base text-[#12241c] outline-none transition-colors placeholder-shown:border-[#c9d6ce] focus:border-[#0f6b4b] [&:-webkit-autofill]:![background-color:#f5f9f6] [&:-webkit-autofill]:![-webkit-text-fill-color:#12241c] [&:-webkit-autofill]:[transition:background-color_9999s_ease]"
                style={{
                    borderColor: error ? '#b3261e' : undefined,
                    paddingRight: rightSlot ? '2.5rem' : undefined,
                }}
            />
            <label
                htmlFor={id}
                className="pointer-events-none absolute left-0 top-[17px] text-base text-[#5f7468] transition-all peer-focus:top-1.5 peer-focus:text-xs peer-focus:font-semibold peer-focus:text-[#0f6b4b] peer-not-placeholder-shown:top-1.5 peer-not-placeholder-shown:text-xs peer-not-placeholder-shown:font-semibold"
                style={{ color: error ? '#b3261e' : undefined }}
            >
                {label}
            </label>
            {rightSlot}
            {error && (
                <p className="mt-1 text-xs" style={{ color: '#b3261e' }}>
                    {error}
                </p>
            )}
        </div>
    );
}

function PwField({
    id,
    name,
    label,
    autoComplete,
    error,
    tabIndex,
}: {
    id: string;
    name: string;
    label: string;
    autoComplete?: string;
    error?: string;
    tabIndex?: number;
}) {
    const [show, setShow] = useState(false);
    return (
        <FloatingField
            id={id}
            name={name}
            label={label}
            type={show ? 'text' : 'password'}
            autoComplete={autoComplete}
            required
            error={error}
            tabIndex={tabIndex}
            rightSlot={
                <button
                    type="button"
                    aria-label={show ? 'Hide password' : 'Show password'}
                    aria-pressed={show}
                    tabIndex={-1}
                    onClick={() => setShow((v) => !v)}
                    className="absolute right-0 top-3 grid h-9 w-9 place-items-center rounded-lg border-0 bg-transparent text-[#5f7468] hover:text-[#12241c]"
                >
                    <EyeIcon open={show} />
                </button>
            }
        />
    );
}

type Props = { tenants: { id: number; name: string }[] };

export default function Register({ tenants }: Props) {
    return (
        <>
            <Head title="Create an account" />

            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                className="flex flex-col gap-0"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="relative mb-5">
                            <label htmlFor="account_type" className="mb-2 block text-sm font-semibold text-[#344b3e]">Account type</label>
                            <select id="account_type" name="account_type" required className="w-full rounded-xl border border-[#c9d6ce] bg-[#f5f9f6] px-3 py-3 text-[#12241c]">
                                <option value="">Choose an account type</option>
                                <option value="student">Student</option>
                                <option value="parent">Parent</option>
                                <option value="teacher">Teacher</option>
                                <option value="staff">Staff</option>
                            </select>
                            {errors.account_type && <p className="mt-1 text-xs text-red-700">{errors.account_type}</p>}
                        </div>
                        <div className="relative mb-5">
                            <label htmlFor="tenant_id" className="mb-2 block text-sm font-semibold text-[#344b3e]">School / madrasa</label>
                            <select id="tenant_id" name="tenant_id" required disabled={tenants.length === 0} className="w-full rounded-xl border border-[#c9d6ce] bg-[#f5f9f6] px-3 py-3 text-[#12241c]">
                                <option value="">{tenants.length ? 'Choose your school' : 'Online registration is not available yet'}</option>
                                {tenants.map((tenant) => <option key={tenant.id} value={tenant.id}>{tenant.name}</option>)}
                            </select>
                            {errors.tenant_id && <p className="mt-1 text-xs text-red-700">{errors.tenant_id}</p>}
                        </div>
                        <FloatingField
                            id="name"
                            name="name"
                            label="Full name"
                            autoComplete="name"
                            maxLength={255}
                            required
                            error={errors.name}
                            tabIndex={1}
                        />

                        <FloatingField
                            id="email"
                            name="email"
                            label="Email address"
                            type="email"
                            autoComplete="email"
                            inputMode="email"
                            maxLength={255}
                            required
                            error={errors.email}
                            tabIndex={2}
                        />

                        <FloatingField
                            id="phone"
                            name="phone"
                            label="Phone number (optional)"
                            type="tel"
                            autoComplete="tel"
                            maxLength={32}
                            error={errors.phone}
                            tabIndex={3}
                        />

                        <PwField
                            id="password"
                            name="password"
                            label="Password"
                            autoComplete="new-password"
                            error={errors.password}
                            tabIndex={4}
                        />

                        <PwField
                            id="password_confirmation"
                            name="password_confirmation"
                            label="Confirm password"
                            autoComplete="new-password"
                            tabIndex={5}
                        />

                        <button
                            type="submit"
                            disabled={processing || tenants.length === 0}
                            tabIndex={6}
                            className="mt-2 flex h-[54px] w-full cursor-pointer items-center justify-center gap-2.5 rounded-full border-0 text-base font-bold text-white transition-[filter,transform] hover:brightness-110 active:scale-[.99] disabled:cursor-progress disabled:opacity-85"
                            style={{
                                background: 'linear-gradient(180deg, #0f6b4b, #0a5239)',
                                boxShadow: '0 10px 22px -10px #0f6b4b',
                            }}
                        >
                            {processing && <Spinner />}
                            {processing ? 'Creating account…' : 'Create account'}
                        </button>

                        <p className="mt-5 text-center text-sm text-[#5f7468]">
                            Already have an account?{' '}
                            <Link
                                href={login()}
                                className="font-semibold text-[#0f6b4b] no-underline hover:underline"
                            >
                                Log in
                            </Link>
                        </p>

                        <p className="mt-3 px-2 text-center text-xs leading-relaxed text-[#5f7468]">
                            Your account remains pending until the selected school administrator reviews it.
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'Create an account',
    description: "Register a parent account to stay connected with your child's learning.",
    wide: true,
};
