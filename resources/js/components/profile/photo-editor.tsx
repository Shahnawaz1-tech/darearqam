import { router } from '@inertiajs/react';
import { Camera, ImageUp, Loader2, Trash2 } from 'lucide-react';
import {
    useId,
    useRef,
    useState,
    type KeyboardEvent,
    type PointerEvent,
} from 'react';
import { useSave } from '@/components/classwork/shared';
import {
    cropToFile,
    maxZoom,
    MIN_SIDE,
    moveCrop,
    startCrop,
    zoomCrop,
    zoomOf,
    type Crop,
    type Size,
} from '@/components/profile/photo-crop';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useInitials } from '@/hooks/use-initials';
import { useI18n } from '@/lib/i18n';

type Picked = { image: HTMLImageElement; size: Size; crop: Crop };

/** The photo follows the arrow, so the square goes the other way. */
const ARROWS: Record<string, [number, number]> = {
    ArrowLeft: [1, 0],
    ArrowRight: [-1, 0],
    ArrowUp: [0, 1],
    ArrowDown: [0, -1],
};

/**
 * A person's photo with a button on it to change it. The photo is cut to a
 * square and made small in the browser, so a large phone photo also works.
 */
export function PhotoEditor({
    name,
    src,
    canRemove,
    uploadUrl,
    removeUrl,
}: {
    name: string;
    src: string | null;
    /** Not when the photo shown is one that the office took. */
    canRemove: boolean;
    uploadUrl: string;
    removeUrl: string;
}) {
    const { t } = useI18n();
    const initials = useInitials()(name);
    const { processing, options } = useSave();
    const [isOpen, setIsOpen] = useState(false);
    const [isDrawing, setIsDrawing] = useState(false);
    const [picked, setPicked] = useState<Picked | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const input = useRef<HTMLInputElement>(null);
    const busy = processing || isDrawing;

    const forget = () => {
        if (picked) URL.revokeObjectURL(picked.image.src);
        setPicked(null);
        setProblem(null);
    };
    const close = () => {
        if (busy) return;
        forget();
        setIsOpen(false);
    };
    const pick = async (file: File | undefined) => {
        if (!file) return;
        const image = new Image();
        image.src = URL.createObjectURL(file);
        try {
            await image.decode();
        } catch {
            URL.revokeObjectURL(image.src);
            setProblem(t('myProfile.photoUnreadable'));

            return;
        }
        const size = { width: image.naturalWidth, height: image.naturalHeight };
        if (Math.min(size.width, size.height) < MIN_SIDE) {
            URL.revokeObjectURL(image.src);
            setProblem(t('myProfile.photoTooSmall', { side: MIN_SIDE }));

            return;
        }
        forget();
        setPicked({ image, size, crop: startCrop(size) });
    };
    const send = (visit: (answers: ReturnType<typeof options>) => void) => {
        setProblem(null);
        const answers = options(() => {
            forget();
            setIsOpen(false);
        });
        visit({
            ...answers,
            onError: (errors) =>
                setProblem(errors.photo ?? Object.values(errors).join(' ')),
        });
    };
    const save = async () => {
        if (!picked || busy) return;
        setIsDrawing(true);
        try {
            const photo = await cropToFile(picked.image, picked.crop);
            send((answers) => router.post(uploadUrl, { photo }, answers));
        } catch {
            setProblem(t('myProfile.photoUnreadable'));
        } finally {
            setIsDrawing(false);
        }
    };

    return (
        <>
            <button
                type="button"
                onClick={() => setIsOpen(true)}
                aria-label={
                    src ? t('myProfile.changePhoto') : t('myProfile.addPhoto')
                }
                className="relative size-24 shrink-0 rounded-full outline-none focus-visible:ring-4 focus-visible:ring-white/70 sm:size-28"
            >
                <Avatar className="size-full border-4 border-white/30">
                    <AvatarImage
                        src={src ?? undefined}
                        alt=""
                        className="object-cover"
                    />
                    <AvatarFallback className="bg-white/15 text-2xl font-bold text-white">
                        {initials}
                    </AvatarFallback>
                </Avatar>
                <span className="absolute end-0 bottom-0 flex size-9 items-center justify-center rounded-full bg-white text-violet-700 shadow-md">
                    <Camera className="size-4.5" aria-hidden />
                </span>
            </button>

            <Dialog open={isOpen} onOpenChange={(open) => !open && close()}>
                <DialogContent className="max-h-[calc(100svh-1rem)] overflow-y-auto sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('myProfile.photo')}</DialogTitle>
                        <DialogDescription>
                            {picked
                                ? t('myProfile.moveHint')
                                : t('myProfile.photoHint')}
                        </DialogDescription>
                    </DialogHeader>

                    {picked ? (
                        <CropStage
                            picked={picked}
                            onChange={(crop) => setPicked({ ...picked, crop })}
                        />
                    ) : (
                        <Avatar className="mx-auto size-44">
                            <AvatarImage
                                src={src ?? undefined}
                                alt={name}
                                className="object-cover"
                            />
                            <AvatarFallback className="bg-(--brand-soft) text-5xl font-bold text-brand-ink">
                                {initials}
                            </AvatarFallback>
                        </Avatar>
                    )}

                    {problem && (
                        <p
                            role="alert"
                            className="text-center text-sm text-danger-ink"
                        >
                            {problem}
                        </p>
                    )}

                    <input
                        ref={input}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        className="hidden"
                        aria-label={t('myProfile.choosePhoto')}
                        onChange={(event) => {
                            void pick(event.target.files?.[0]);
                            // The same file can be chosen again.
                            event.target.value = '';
                        }}
                    />
                    <div className="flex flex-col gap-2 sm:flex-row sm:justify-center">
                        {picked ? (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 sm:min-h-10"
                                    disabled={busy}
                                    onClick={() => input.current?.click()}
                                >
                                    {t('myProfile.chooseAnother')}
                                </Button>
                                <Button
                                    type="button"
                                    className="order-first min-h-11 sm:order-none sm:min-h-10"
                                    disabled={busy}
                                    onClick={() => void save()}
                                >
                                    {busy && (
                                        <Loader2
                                            className="animate-spin"
                                            aria-hidden
                                        />
                                    )}
                                    {busy
                                        ? t('classwork.saving')
                                        : t('myProfile.savePhoto')}
                                </Button>
                            </>
                        ) : (
                            <>
                                <Button
                                    type="button"
                                    className="min-h-11 sm:min-h-10"
                                    disabled={busy}
                                    onClick={() => input.current?.click()}
                                >
                                    <ImageUp aria-hidden />
                                    {t('myProfile.choosePhoto')}
                                </Button>
                                {canRemove && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-11 text-danger-ink sm:min-h-10"
                                        disabled={busy}
                                        onClick={() =>
                                            send((answers) =>
                                                router.delete(
                                                    removeUrl,
                                                    answers,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 aria-hidden />
                                        {t('myProfile.removePhoto')}
                                    </Button>
                                )}
                            </>
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}

/** The photo behind a round window. It is dragged, and zoomed with the slider. */
function CropStage({
    picked: { image, size, crop },
    onChange,
}: {
    picked: Picked;
    onChange: (crop: Crop) => void;
}) {
    const { t } = useI18n();
    const slider = useId();
    const last = useRef<{ x: number; y: number } | null>(null);
    const share = (pixels: number) => `${(pixels / crop.side) * 100}%`;

    const drag = (event: PointerEvent<HTMLDivElement>) => {
        if (!last.current) return;
        const scale = crop.side / event.currentTarget.clientWidth;
        onChange(
            moveCrop(
                size,
                crop,
                (last.current.x - event.clientX) * scale,
                (last.current.y - event.clientY) * scale,
            ),
        );
        last.current = { x: event.clientX, y: event.clientY };
    };
    const nudge = (event: KeyboardEvent) => {
        const way = ARROWS[event.key];
        if (!way) return;
        event.preventDefault();
        const step = crop.side / 20;
        onChange(moveCrop(size, crop, way[0] * step, way[1] * step));
    };
    const drop = () => {
        last.current = null;
    };

    return (
        <div className="grid justify-items-center gap-4">
            <div
                role="group"
                tabIndex={0}
                aria-label={t('myProfile.moveHint')}
                className="relative aspect-square w-full max-w-64 cursor-move touch-none overflow-hidden rounded-full bg-muted ring-2 ring-border outline-none select-none focus-visible:ring-4 focus-visible:ring-ring"
                onPointerDown={(event) => {
                    event.currentTarget.setPointerCapture(event.pointerId);
                    last.current = { x: event.clientX, y: event.clientY };
                }}
                onPointerMove={drag}
                onPointerUp={drop}
                onPointerCancel={drop}
                onKeyDown={nudge}
            >
                <img
                    src={image.src}
                    alt=""
                    draggable={false}
                    className="pointer-events-none absolute max-w-none"
                    style={{
                        width: share(size.width),
                        height: share(size.height),
                        left: share(-crop.x),
                        top: share(-crop.y),
                    }}
                />
            </div>
            {maxZoom(size) > 1.05 && (
                <label
                    htmlFor={slider}
                    className="flex w-full max-w-64 items-center gap-3 text-sm font-medium"
                >
                    {t('myProfile.zoom')}
                    <input
                        id={slider}
                        type="range"
                        className="h-10 min-w-0 flex-1 accent-brand"
                        min={1}
                        max={maxZoom(size)}
                        step={0.01}
                        value={zoomOf(size, crop)}
                        onChange={(event) =>
                            onChange(
                                zoomCrop(
                                    size,
                                    crop,
                                    Number(event.target.value),
                                ),
                            )
                        }
                    />
                </label>
            )}
        </div>
    );
}
