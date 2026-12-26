import React, { useEffect, useRef } from "react";
import jsQR from "jsqr";
import { Button } from "@/components/ui";

const SCAN_INTERVAL_MS = 150;

const cameraErrorMessage = (error) => {
    if (!window.isSecureContext) {
        return "Browser hanya mengizinkan kamera pada alamat HTTPS atau localhost. Gunakan scanner fisik / input kode manual di bawah.";
    }

    if (error?.name === "NotAllowedError") {
        return "Izin kamera ditolak. Izinkan akses kamera di browser, atau gunakan input kode manual di bawah.";
    }

    return "Kamera tidak dapat diakses. Gunakan scanner fisik / input kode manual di bawah.";
};

/**
 * Menampilkan kamera dan membaca QR sampai komponen ditutup.
 */
export function QrCamera({ onDetect, onError, onStop }) {
    const videoRef = useRef(null);
    const handlers = useRef({ onDetect, onError });
    handlers.current = { onDetect, onError };

    useEffect(() => {
        const canvas = document.createElement("canvas");
        const context = canvas.getContext("2d", { willReadFrequently: true });
        let stream = null;
        let timer = null;
        let closed = false;

        const scan = () => {
            const video = videoRef.current;
            if (closed || !video) return;

            if (video.readyState >= video.HAVE_CURRENT_DATA && video.videoWidth) {
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                context.drawImage(video, 0, 0);
                const image = context.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(image.data, image.width, image.height);
                if (code?.data) handlers.current.onDetect(code.data);
            }

            timer = setTimeout(scan, SCAN_INTERVAL_MS);
        };

        const start = async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: "environment" },
                });
                if (closed) {
                    stream.getTracks().forEach((track) => track.stop());
                    return;
                }
                videoRef.current.srcObject = stream;
                await videoRef.current.play();
                scan();
            } catch (error) {
                if (!closed) handlers.current.onError(cameraErrorMessage(error));
            }
        };

        start();

        return () => {
            closed = true;
            clearTimeout(timer);
            stream?.getTracks().forEach((track) => track.stop());
        };
    }, []);

    return (
        <div className="relative rounded-lg overflow-hidden bg-black aspect-video flex items-center justify-center">
            <video
                ref={videoRef}
                className="w-full h-full object-cover"
                playsInline
                muted
            />
            <div className="absolute inset-0 border-2 border-emerald-500/50 pointer-events-none flex items-center justify-center">
                <div className="size-36 border-2 border-dashed border-emerald-400 rounded-lg animate-pulse" />
            </div>
            <Button
                type="button"
                size="sm"
                variant="secondary"
                onClick={onStop}
                className="absolute bottom-2 right-2 text-xs"
            >
                Matikan Kamera
            </Button>
        </div>
    );
}
