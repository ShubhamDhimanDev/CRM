import { useEffect, useRef } from 'react';
import type { PointerEvent, RefObject } from 'react';

/** The drawing in pixels, whatever the size on the screen. */
const WIDTH = 900;
const HEIGHT = 360;

type Props = {
    canvas: RefObject<HTMLCanvasElement | null>;
    /** The ids of its help text and error. */
    describedBy: string;
    /** Called with the first stroke. */
    onDraw: () => void;
};

/** A white area to sign on with a finger, a pen or the mouse. */
export function SignaturePad({ canvas, describedBy, onDraw }: Props) {
    const last = useRef<{ x: number; y: number } | null>(null);

    useEffect(() => {
        clearSignature(canvas.current);
    }, [canvas]);

    function position(event: PointerEvent<HTMLCanvasElement>) {
        const area = event.currentTarget.getBoundingClientRect();

        return {
            x: ((event.clientX - area.left) / area.width) * WIDTH,
            y: ((event.clientY - area.top) / area.height) * HEIGHT,
        };
    }

    function draw(event: PointerEvent<HTMLCanvasElement>) {
        const context = canvas.current?.getContext('2d');

        if (!last.current || !context) {
            return;
        }

        const next = position(event);
        context.strokeStyle = '#111827';
        context.lineWidth = 5;
        context.lineCap = 'round';
        context.beginPath();
        context.moveTo(last.current.x, last.current.y);
        context.lineTo(next.x, next.y);
        context.stroke();
        last.current = next;
    }

    return (
        <canvas
            ref={canvas}
            width={WIDTH}
            height={HEIGHT}
            role="img"
            aria-label="Area to sign in"
            aria-describedby={describedBy}
            className="w-full cursor-crosshair touch-none rounded-lg border border-input bg-white"
            style={{ aspectRatio: `${WIDTH} / ${HEIGHT}` }}
            onPointerDown={(event) => {
                event.currentTarget.setPointerCapture(event.pointerId);
                last.current = position(event);
                draw(event);
                onDraw();
            }}
            onPointerMove={draw}
            onPointerUp={() => (last.current = null)}
            onPointerCancel={() => (last.current = null)}
        />
    );
}

export function clearSignature(canvas: HTMLCanvasElement | null) {
    const context = canvas?.getContext('2d');

    if (context) {
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, WIDTH, HEIGHT);
    }
}
