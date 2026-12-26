import { Form } from '@inertiajs/react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/lib/i18n';

export default function DeleteUser({
    blocked,
}: {
    /** Why this account cannot be deleted now. It replaces the button. */
    blocked?: string;
}) {
    const { t } = useI18n();
    const passwordInput = useRef<HTMLInputElement>(null);

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title={t('deleteUser.deleteAccount')}
                description={t('deleteUser.deleteYourAccountAndAll')}
            />
            <div className="space-y-4 rounded-lg border border-danger-border bg-danger-soft p-4">
                <div className="relative space-y-0.5 text-danger-ink">
                    <p className="font-medium">{t('deleteUser.warning')}</p>
                    <p className="text-sm">
                        {t('deleteUser.pleaseProceedWithCautionThis')}
                    </p>
                </div>

                {blocked ? (
                    <p className="text-sm font-medium text-danger-ink">
                        {blocked}
                    </p>
                ) : (
                    <Dialog>
                        <DialogTrigger asChild>
                            <Button
                                variant="destructive"
                                data-test="delete-user-button"
                            >
                                {t('deleteUser.deleteAccount')}
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>
                                {t('deleteUser.areYouSureYouWant')}
                            </DialogTitle>
                            <DialogDescription>
                                {t('deleteUser.onceYourAccountIsDeleted')}
                            </DialogDescription>

                            <Form
                                {...ProfileController.destroy.form()}
                                options={{
                                    preserveScroll: true,
                                }}
                                onError={() => passwordInput.current?.focus()}
                                resetOnSuccess
                                className="space-y-6"
                            >
                                {({
                                    resetAndClearErrors,
                                    processing,
                                    errors,
                                }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor="password"
                                                className="sr-only"
                                            >
                                                {t('deleteUser.password')}
                                            </Label>

                                            <PasswordInput
                                                id="password"
                                                name="password"
                                                ref={passwordInput}
                                                placeholder={t(
                                                    'deleteUser.password',
                                                )}
                                                autoComplete="current-password"
                                            />

                                            <InputError
                                                message={errors.password}
                                            />
                                            <InputError
                                                message={errors.tenant}
                                            />
                                        </div>

                                        <DialogFooter className="gap-2">
                                            <DialogClose asChild>
                                                <Button
                                                    variant="secondary"
                                                    onClick={() =>
                                                        resetAndClearErrors()
                                                    }
                                                >
                                                    {t(
                                                        'admission.form.copy.cancel',
                                                    )}
                                                </Button>
                                            </DialogClose>

                                            <Button
                                                variant="destructive"
                                                disabled={processing}
                                                asChild
                                            >
                                                <button
                                                    type="submit"
                                                    data-test="confirm-delete-user-button"
                                                >
                                                    {t(
                                                        'deleteUser.deleteAccount',
                                                    )}
                                                </button>
                                            </Button>
                                        </DialogFooter>
                                    </>
                                )}
                            </Form>
                        </DialogContent>
                    </Dialog>
                )}
            </div>
        </div>
    );
}
