import { Head, Link, usePage } from '@inertiajs/react';
import { login } from '@/routes';

export default function RegistrationSuccess() {
    const { flash } = usePage<{ flash: { registration_verified?: boolean } }>().props;

    return <>
        <Head title="Registration submitted" />
        <div className="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center sm:p-9">
            <div className="mx-auto mb-4 grid h-12 w-12 place-items-center rounded-full bg-emerald-700 text-2xl text-white" aria-hidden="true">✓</div>
            <h1 className="text-xl font-bold text-emerald-950">{flash.registration_verified ? 'Email verified' : 'Registration submitted'}</h1>
            <p className="mt-3 leading-relaxed text-emerald-900">{flash.registration_verified ? 'Your email address is verified. Your account is now awaiting administrator approval. You can sign in after the administrator approves your registration.' : 'Your registration has been submitted successfully. Your account is awaiting administrator approval. You will be able to access your dashboard after approval.'}</p>
            <Link href={login()} className="mt-6 inline-flex min-h-11 items-center rounded-full bg-emerald-800 px-6 font-semibold text-white no-underline hover:bg-emerald-900">Continue to login</Link>
        </div>
    </>;
}

RegistrationSuccess.layout = { title: 'Registration submitted', description: 'Your school will review your request.' };
