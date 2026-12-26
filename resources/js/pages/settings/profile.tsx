import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Building2,
    CalendarDays,
    CheckCircle2,
    KeyRound,
    MailWarning,
    ShieldCheck,
    Trash2,
    Upload,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Field } from '@/components/classwork/shared';
import DeleteUser from '@/components/delete-user';
import { cardClass, inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { edit, update } from '@/routes/profile';
import { edit as security } from '@/routes/security';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

interface PageProps extends Record<string, unknown> {
    auth: Auth;
    mustVerifyEmail: boolean;
    status?: string;
    isLastPlatformAdmin: boolean;
    tenant: { id: number; name: string; role: string } | null;
    userData: {
        created_at: string;
        is_platform_admin: boolean;
        platform_role: string | null;
    };
}

const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

export default function Profile({
    mustVerifyEmail,
    status,
    isLastPlatformAdmin,
    tenant,
    userData,
}: PageProps) {
    const { t } = useI18n();
    const { user } = usePage<PageProps>().props.auth;
    const initials = useInitials()(user.name);
    const photoInput = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(user.avatar ?? null);
    const verified = Boolean(user.email_verified_at);

    const { data, setData, post, processing, errors } = useForm<{
        _method: string;
        name: string;
        email: string;
        phone: string;
        avatar: File | null;
        remove_avatar: boolean;
    }>({
        _method: 'PATCH',
        name: user.name,
        email: user.email,
        phone: user.phone ?? '',
        avatar: null,
        remove_avatar: false,
    });

    useEffect(() => {
        if (!data.avatar) setPreview(user.avatar ?? null);
    }, [user.avatar, data.avatar]);

    useEffect(
        () => () => {
            if (preview?.startsWith('blob:')) URL.revokeObjectURL(preview);
        },
        [preview],
    );

    function choosePhoto(file: File | undefined) {
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) {
            toast.error(t('profile.imageSizeMustBeLess'));
            return;
        }
        if (!PHOTO_TYPES.includes(file.type)) {
            toast.error(t('profile.onlyJpgPngAndWebp'));
            return;
        }
        setData((now) => ({ ...now, avatar: file, remove_avatar: false }));
        setPreview(URL.createObjectURL(file));
    }

    function removePhoto() {
        setPreview(null);
        setData((now) => ({ ...now, avatar: null, remove_avatar: true }));
        if (photoInput.current) photoInput.current.value = '';
    }

    function save(event: FormEvent) {
        event.preventDefault();
        post(update.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setData((now) => ({
                    ...now,
                    avatar: null,
                    remove_avatar: false,
                }));
                toast.success(t('profile.profileUpdatedSuccessfully'));
            },
            onError: (failed) =>
                toast.error(
                    Object.values(failed)[0] ||
                        t('profile.failedToUpdateProfile'),
                ),
        });
    }

    const role = userData.is_platform_admin
        ? t('profile.role.platform')
        : userData.platform_role && !tenant
          ? t('profile.role.platformStaff')
          : tenant
            ? t(`role.${tenant.role}` as TranslationKey)
            : t('profile.role.member');
    const place = tenant
        ? {
              name: tenant.name,
              text: t('profile.roleIn', {
                  role: t(`role.${tenant.role}` as TranslationKey),
              }),
          }
        : userData.platform_role
          ? {
                name: t('nav.group.platform'),
                text: t(
                    userData.is_platform_admin
                        ? 'profile.platformPlace'
                        : 'profile.platformStaffPlace',
                ),
            }
          : { name: t('profile.noMadrasa'), text: t('profile.noMadrasaBody') };

    return (
        <>
            <Head title={t('profile.profileSettings')} />

            <div className="grid gap-5">
                <section
                    aria-label={user.name}
                    className={`${cardClass} flex flex-col gap-4 sm:flex-row sm:items-center`}
                >
                    <Avatar className="size-20 rounded-full border border-border">
                        <AvatarImage
                            src={preview ?? undefined}
                            alt=""
                            className="size-full object-cover"
                        />
                        <AvatarFallback className="bg-brand text-2xl font-bold text-brand-foreground">
                            {initials}
                        </AvatarFallback>
                    </Avatar>
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="text-xl font-bold break-words">
                                {user.name}
                            </h3>
                            <span className="rounded-md bg-subtle px-2 py-0.5 text-xs font-semibold">
                                {role}
                            </span>
                        </div>
                        <p className="mt-0.5 text-sm break-all text-muted-foreground">
                            <bdi>{user.email}</bdi>
                        </p>
                        <ul className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            {tenant && (
                                <li className="flex items-center gap-1.5">
                                    <Building2
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    {tenant.name}
                                </li>
                            )}
                            <li className="flex items-center gap-1.5">
                                <CalendarDays
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                {t('profile.joined')} {userData.created_at}
                            </li>
                        </ul>
                    </div>
                    <span
                        className={`inline-flex w-fit items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ${verified ? 'bg-success-soft text-success-ink' : 'bg-warning-soft text-warning-ink'}`}
                    >
                        {verified ? (
                            <CheckCircle2
                                className="size-3.5"
                                aria-hidden="true"
                            />
                        ) : (
                            <MailWarning
                                className="size-3.5"
                                aria-hidden="true"
                            />
                        )}
                        {t(
                            verified
                                ? 'profile.emailConfirmed'
                                : 'profile.emailNotConfirmed',
                        )}
                    </span>
                </section>

                <form onSubmit={save} className="grid gap-5">
                    <section className={cardClass}>
                        <h3 className="font-semibold">
                            {t('profile.profilePhoto')}
                        </h3>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('profile.supportsJpgPngOrWebp')}
                        </p>
                        <div className="mt-4 flex flex-wrap items-center gap-3">
                            <Avatar className="size-16 rounded-2xl border border-border">
                                <AvatarImage
                                    src={preview ?? undefined}
                                    alt=""
                                    className="size-full object-cover"
                                />
                                <AvatarFallback className="rounded-2xl bg-brand text-lg font-bold text-brand-foreground">
                                    {initials}
                                </AvatarFallback>
                            </Avatar>
                            <input
                                ref={photoInput}
                                type="file"
                                accept={PHOTO_TYPES.join(',')}
                                className="sr-only"
                                tabIndex={-1}
                                aria-label={t('profile.uploadNewPhoto')}
                                onChange={(event) =>
                                    choosePhoto(event.target.files?.[0])
                                }
                            />
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => photoInput.current?.click()}
                            >
                                <Upload aria-hidden="true" />
                                {t('profile.uploadNewPhoto')}
                            </Button>
                            {preview && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="text-danger-ink hover:bg-danger-soft hover:text-danger-ink"
                                    onClick={removePhoto}
                                >
                                    <Trash2 aria-hidden="true" />
                                    {t('admission.form.remove')}
                                </Button>
                            )}
                        </div>
                        <InputError message={errors.avatar} className="mt-2" />
                    </section>

                    <section className={cardClass}>
                        <h3 className="font-semibold">
                            {t('profile.personalInformation')}
                        </h3>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('profile.updateYourPersonalDetailsAnd')}
                        </p>
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            <Field
                                label={t('profile.fullName')}
                                needed
                                error={errors.name}
                            >
                                <input
                                    required
                                    maxLength={255}
                                    autoComplete="name"
                                    className={inputClass}
                                    aria-invalid={Boolean(errors.name)}
                                    value={data.name}
                                    onChange={(event) =>
                                        setData('name', event.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label={t('profile.phoneNumber')}
                                error={errors.phone}
                            >
                                <input
                                    type="tel"
                                    dir="ltr"
                                    autoComplete="tel"
                                    className={inputClass}
                                    aria-invalid={Boolean(errors.phone)}
                                    value={data.phone}
                                    onChange={(event) =>
                                        setData('phone', event.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label={t('profile.emailAddress')}
                                needed
                                error={errors.email}
                                className="sm:col-span-2"
                            >
                                <input
                                    required
                                    type="email"
                                    dir="ltr"
                                    autoComplete="email"
                                    className={inputClass}
                                    aria-invalid={Boolean(errors.email)}
                                    value={data.email}
                                    onChange={(event) =>
                                        setData('email', event.target.value)
                                    }
                                />
                            </Field>
                        </div>
                        {mustVerifyEmail && !verified && (
                            <div className="mt-3 rounded-xl border border-warning-border bg-warning-soft p-3 text-sm text-warning-ink">
                                <p>
                                    {t('profile.yourEmailAddressIsUnverified')}{' '}
                                    <Link
                                        href={send()}
                                        as="button"
                                        className="font-semibold underline"
                                    >
                                        {t('profile.clickHereToReSend')}
                                    </Link>
                                </p>
                                {status === 'verification-link-sent' && (
                                    <p role="status" className="mt-1">
                                        {t('profile.aNewVerificationLinkHas')}
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="mt-5 flex justify-end border-t border-border pt-4">
                            <Button
                                type="submit"
                                disabled={processing}
                                className="max-sm:w-full"
                            >
                                {processing
                                    ? t('mobile.saving')
                                    : t('profile.saveChanges')}
                            </Button>
                        </div>
                    </section>
                </form>

                <div className="grid gap-5 sm:grid-cols-2">
                    <section className={`${cardClass} flex flex-col`}>
                        <h3 className="flex items-center gap-2 font-semibold break-words">
                            {userData.platform_role && !tenant ? (
                                <ShieldCheck
                                    className="size-4 shrink-0 text-brand-ink"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Building2
                                    className="size-4 shrink-0 text-brand-ink"
                                    aria-hidden="true"
                                />
                            )}
                            {place.name}
                        </h3>
                        <p className="mt-1 mb-4 text-sm text-muted-foreground">
                            {place.text}
                        </p>
                        <Link
                            href={dashboard()}
                            className="mt-auto inline-flex items-center gap-1 text-sm font-semibold text-brand-ink hover:underline"
                        >
                            {t('profile.openDashboard')}
                            <ArrowRight
                                className="size-4 rtl:rotate-180"
                                aria-hidden="true"
                            />
                        </Link>
                    </section>
                    <section className={`${cardClass} flex flex-col`}>
                        <h3 className="flex items-center gap-2 font-semibold">
                            <KeyRound
                                className="size-4 shrink-0 text-brand-ink"
                                aria-hidden="true"
                            />
                            {t('profile.password')}
                        </h3>
                        <p className="mt-1 mb-4 text-sm text-muted-foreground">
                            {t('profile.passwordBody')}
                        </p>
                        <Link
                            href={security()}
                            className="mt-auto inline-flex items-center gap-1 text-sm font-semibold text-brand-ink hover:underline"
                        >
                            {t('profile.changePassword')}
                            <ArrowRight
                                className="size-4 rtl:rotate-180"
                                aria-hidden="true"
                            />
                        </Link>
                    </section>
                </div>

                <DeleteUser
                    blocked={
                        isLastPlatformAdmin
                            ? t('deleteUser.lastPlatformAdmin')
                            : undefined
                    }
                />
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: edit(),
        },
    ],
};
