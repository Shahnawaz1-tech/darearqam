import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Camera, CameraOff } from 'lucide-react';
import { Button } from '@/components/ui/button';

type DetectedCode = { rawValue: string };
type Detector = { detect: (source: HTMLVideoElement) => Promise<DetectedCode[]> };
type DetectorConstructor = new (options?: { formats?: string[] }) => Detector;

export function QrScanner({ endpoint, title = 'Scan an ID card QR code' }: { endpoint: string; title?: string }) {
    const video = useRef<HTMLVideoElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const sending = useRef(false);
    const [cameraOn, setCameraOn] = useState(false);
    const [token, setToken] = useState('');
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');

    useEffect(() => () => stream.current?.getTracks().forEach((track) => track.stop()), []);
    useEffect(() => {
        if (cameraOn && video.current && stream.current) video.current.srcObject = stream.current;
    }, [cameraOn]);

    async function submit(value: string) {
        const clean = value.trim();
        if (!clean || sending.current) return;
        sending.current = true;
        setError('');
        router.post(endpoint, { token: clean }, {
            preserveScroll: true,
            onSuccess: () => { setMessage('Scan submitted. Check the result message above.'); setToken(''); },
            onError: () => setError('This QR code could not be accepted. Check the person, session and class permissions.'),
            onFinish: () => { sending.current = false; },
        });
    }

    async function toggleCamera() {
        if (stream.current) {
            stream.current.getTracks().forEach((track) => track.stop());
            stream.current = null;
            setCameraOn(false);
            return;
        }
        const DetectorImpl = (window as Window & { BarcodeDetector?: DetectorConstructor }).BarcodeDetector;
        if (!DetectorImpl) { setError('QR camera scanning is not supported in this browser. Use a USB QR scanner or enter the card code.'); return; }
        try {
            const media = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            stream.current = media;
            setCameraOn(true);
            const detector = new DetectorImpl({ formats: ['qr_code'] });
            const scan = async () => {
                if (!stream.current || !video.current || sending.current) return;
                try {
                    const codes = await detector.detect(video.current);
                    if (codes[0]?.rawValue) { await submit(codes[0].rawValue); }
                } catch { /* Wait for the next camera frame. */ }
                if (stream.current) window.setTimeout(scan, 450);
            };
            window.setTimeout(scan, 450);
        } catch {
            setError('Camera access failed. Allow camera access or use a USB QR scanner.');
        }
    }

    return <section className="grid gap-3 rounded-xl border bg-card p-4 sm:p-5">
        <div><h3 className="font-semibold">{title}</h3><p className="text-sm text-muted-foreground">Use the rear camera on a phone or a USB scanner connected to this device.</p></div>
        {cameraOn && <video ref={video} autoPlay muted playsInline className="mx-auto max-h-72 w-full rounded-lg bg-black object-cover" />}
        <div className="flex flex-wrap gap-2">
            <Button type="button" variant="outline" onClick={toggleCamera}>{cameraOn ? <CameraOff className="mr-2 size-4" /> : <Camera className="mr-2 size-4" />}{cameraOn ? 'Stop camera' : 'Open camera'}</Button>
        </div>
        <form className="flex flex-col gap-2 sm:flex-row" onSubmit={(event) => { event.preventDefault(); void submit(token); }}>
            <input value={token} onChange={(event) => setToken(event.target.value)} autoComplete="off" aria-label="QR token from scanner" placeholder="USB scanner input / QR token" className="h-10 min-w-0 flex-1 rounded-md border bg-background px-3 text-sm" />
            <Button type="submit" disabled={!token.trim() || sending.current}>Submit scan</Button>
        </form>
        {message && <p role="status" className="text-sm text-emerald-700">{message}</p>}
        {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
    </section>;
}
