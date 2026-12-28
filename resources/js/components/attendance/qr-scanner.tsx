import { Camera, CameraOff } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';

type Detector = {
    detect: (source: HTMLVideoElement) => Promise<{ rawValue: string }[]>;
};
type DetectorConstructor = {
    new (options: { formats: string[] }): Detector;
    getSupportedFormats?: () => Promise<string[]>;
};
type Decode = (video: HTMLVideoElement) => Promise<string | null>;

/** A card held in front of the camera must be read once, not on every frame. */
const SAME_CARD_PAUSE_MS = 4000;

/** The QR code and the barcode of our cards. */
const FORMATS = ['qr_code', 'code_128'];

/**
 * The browser's own reader knows both. Some browsers have none, so jsQR is
 * loaded for them: it reads the QR code, which is on every card.
 */
async function createDecoder(): Promise<Decode> {
    const Native = (window as { BarcodeDetector?: DetectorConstructor })
        .BarcodeDetector;

    if (Native) {
        const formats = (await Native.getSupportedFormats?.()) ?? [];

        if (formats.includes('qr_code')) {
            const detector = new Native({
                formats: FORMATS.filter((format) => formats.includes(format)),
            });

            return async (video) =>
                (await detector.detect(video))[0]?.rawValue ?? null;
        }
    }

    const { default: jsQR } = await import('jsqr');
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });

    return async (video) => {
        if (!context || !video.videoWidth) {
            return null;
        }

        const scale = Math.min(1, 640 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        const frame = context.getImageData(0, 0, canvas.width, canvas.height);

        return jsQR(frame.data, frame.width, frame.height)?.data || null;
    };
}

function cameraProblem(error: unknown): string {
    const name = error instanceof DOMException ? error.name : '';

    if (name === 'NotAllowedError' || name === 'SecurityError') {
        return 'scanner.denied';
    }

    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
        return 'scanner.noCamera';
    }

    return 'scanner.busy';
}

export function QrScanner({ onCode }: { onCode: (value: string) => void }) {
    const { t } = useTranslation();
    const video = useRef<HTMLVideoElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const timer = useRef<number | undefined>(undefined);
    // Each start or stop gets a new number, so a slow, outdated start gives up.
    const run = useRef(0);
    const lastSeen = useRef({ value: '', at: 0 });
    const handler = useRef(onCode);
    const [state, setState] = useState<'off' | 'starting' | 'on'>('off');
    const [problem, setProblem] = useState('');
    const [cameras, setCameras] = useState<MediaDeviceInfo[]>([]);
    const [cameraId, setCameraId] = useState('');

    useEffect(() => {
        handler.current = onCode;
    }, [onCode]);

    function release() {
        run.current += 1;
        window.clearTimeout(timer.current);
        stream.current?.getTracks().forEach((track) => track.stop());
        stream.current = null;
    }

    useEffect(() => release, []);

    function stop() {
        release();
        setState('off');
    }

    async function start(deviceId?: string) {
        release();
        const current = run.current;
        setProblem('');

        if (!navigator.mediaDevices?.getUserMedia) {
            setState('off');
            setProblem(
                window.isSecureContext
                    ? 'scanner.noCamera'
                    : 'scanner.insecure',
            );

            return;
        }

        setState('starting');

        try {
            const media = await navigator.mediaDevices.getUserMedia({
                video: {
                    // The thin bars of a barcode need a sharp picture.
                    width: { ideal: 1280 },
                    ...(deviceId
                        ? { deviceId: { exact: deviceId } }
                        : { facingMode: 'environment' }),
                },
            });

            if (current !== run.current || !video.current) {
                media.getTracks().forEach((track) => track.stop());

                return;
            }

            stream.current = media;
            video.current.srcObject = media;
            await video.current.play();
            const decode = await createDecoder();
            const devices = await navigator.mediaDevices.enumerateDevices();

            if (current !== run.current) {
                return;
            }

            setCameras(
                devices.filter(
                    (device) => device.kind === 'videoinput' && device.deviceId,
                ),
            );
            setCameraId(
                media.getVideoTracks()[0]?.getSettings().deviceId ?? '',
            );
            setState('on');

            const read = async () => {
                if (current !== run.current || !video.current) {
                    return;
                }

                try {
                    const value = await decode(video.current);

                    if (value && current === run.current) {
                        const now = Date.now();
                        const repeated =
                            value === lastSeen.current.value &&
                            now - lastSeen.current.at < SAME_CARD_PAUSE_MS;
                        lastSeen.current = { value, at: now };

                        if (!repeated) {
                            navigator.vibrate?.(80);
                            handler.current(value);
                        }
                    }
                } catch {
                    // A frame that cannot be read is skipped.
                }

                if (current === run.current) {
                    timer.current = window.setTimeout(read, 300);
                }
            };

            void read();
        } catch (error) {
            if (current !== run.current) {
                return;
            }

            release();
            setState('off');
            setProblem(cameraProblem(error));
        }
    }

    return (
        <div className="grid gap-3">
            <div
                className={
                    state === 'off'
                        ? 'hidden'
                        : 'relative overflow-hidden rounded-xl bg-black'
                }
            >
                <video
                    ref={video}
                    muted
                    playsInline
                    className="mx-auto aspect-[4/3] max-h-[55vh] w-full object-cover"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 m-auto aspect-square h-2/3 rounded-2xl border-4 border-white/80"
                />
            </div>
            {state === 'on' && (
                <p className="text-sm text-muted-foreground">
                    {t('scanner.aim')}
                </p>
            )}
            <div className="flex flex-col gap-2 sm:flex-row">
                {state === 'off' ? (
                    <Button
                        type="button"
                        className="h-12 sm:flex-1"
                        onClick={() => void start(cameraId || undefined)}
                    >
                        <Camera className="size-5" aria-hidden="true" />
                        {t('scanner.start')}
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        className="h-12 sm:flex-1"
                        onClick={stop}
                    >
                        <CameraOff className="size-5" aria-hidden="true" />
                        {state === 'starting'
                            ? t('scanner.starting')
                            : t('scanner.stop')}
                    </Button>
                )}
                {state === 'on' && cameras.length > 1 && (
                    <select
                        aria-label={t('scanner.chooseCamera')}
                        value={cameraId}
                        onChange={(event) => void start(event.target.value)}
                        className="h-12 min-w-0 rounded-md border bg-background px-3 text-sm sm:flex-1"
                    >
                        {cameras.map((camera, index) => (
                            <option
                                key={camera.deviceId}
                                value={camera.deviceId}
                            >
                                {camera.label ||
                                    t('scanner.cameraNumber', {
                                        number: index + 1,
                                    })}
                            </option>
                        ))}
                    </select>
                )}
            </div>
            {problem && (
                <p role="alert" className="text-sm text-destructive">
                    {t(problem)}
                </p>
            )}
        </div>
    );
}
