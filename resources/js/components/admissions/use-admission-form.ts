import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    answered,
    GUARDIAN_KEYS,
    showFirstError,
    startAnswers,
    toPayload,
    type AdmissionAnswers,
    type Answer,
    type FormErrors,
    type FormField,
    type FormSection,
} from './form';

type Extra = Record<
    string,
    string | number | boolean | null | Record<string, string>
>;

/** The answers and files of one admission form, on the website and in the office. */
export function useAdmissionForm(
    sections: FormSection[],
    values: Record<string, unknown> = {},
    custom: Record<string, unknown> = {},
) {
    const [data, setData] = useState<AdmissionAnswers>(() => ({
        answers: startAnswers(sections, values, custom),
        uploads: {},
    }));
    const [errors, setErrors] = useState<FormErrors>({});
    const [processing, setProcessing] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);
    const guardian = sections
        .flatMap((section) => section.fields)
        .find((field) => field.key === 'guardian_name');
    const canBeFather = guardian !== undefined && !guardian.required;
    const [isFather, setIsFather] = useState(
        canBeFather && !values.guardian_name,
    );
    const skipGuardian = canBeFather && isFather;

    const forget = (name: string) =>
        setErrors((before) => {
            const { [name]: _, ...rest } = before;

            return rest;
        });

    return {
        data,
        errors,
        setErrors,
        processing,
        progress,
        /** The box "the father is the guardian" stands above the guardian's name. */
        asksGuardian: (section: FormSection) =>
            canBeFather && section.fields.includes(guardian),
        isFather,
        setIsFather,
        fields: (section: FormSection): FormField[] =>
            skipGuardian
                ? section.fields.filter(
                      (field) => !GUARDIAN_KEYS.includes(field.key),
                  )
                : // Someone else is the guardian, so that person has a name.
                  section.fields.map((field) =>
                      field === guardian ? { ...field, required: true } : field,
                  ),
        answer: (key: string, value: Answer) => {
            setData((before) => ({
                ...before,
                answers: answered(sections, before.answers, key, value),
            }));
            forget(key);
            forget(`custom.${key}`);
        },
        upload: (name: string, file: File | null) => {
            setData((before) => ({
                ...before,
                uploads: { ...before.uploads, [name]: file },
            }));
            forget(name);
        },
        send(
            method: 'post' | 'patch',
            url: string,
            extra: Extra = {},
            onError?: (errors: FormErrors) => void,
        ) {
            if (processing) return;
            const files = method === 'post';
            const payload = {
                ...toPayload(sections, data, files),
                ...(skipGuardian
                    ? Object.fromEntries(
                          GUARDIAN_KEYS.map((key) => [key, null]),
                      )
                    : {}),
                ...extra,
            };
            router[method](url, payload, {
                preserveScroll: 'errors',
                preserveState: 'errors',
                forceFormData: files,
                onStart: () => setProcessing(true),
                onProgress: (event) =>
                    setProgress(
                        event?.percentage === undefined
                            ? null
                            : Math.round(event.percentage),
                    ),
                onError: (failed) => {
                    setErrors(failed);
                    onError?.(failed);
                    showFirstError();
                },
                onFinish: () => {
                    setProcessing(false);
                    setProgress(null);
                },
            });
        },
    };
}
