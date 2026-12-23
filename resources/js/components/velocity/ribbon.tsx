/**
 * The ribbon at the top of Home: three bands of fine lines (gold, blue, violet) that twist as they rise.
 * Only drawn on the default background; the stylesheet (look.css) hides it on a wallpaper and on phones.
 */
const W = 1000;
const H = 330;

/** Colour, where the climb starts and ends (0-1 across), start and end height, half width, twists, phase, lines, sway. */
const BANDS: [string, number, number, number, number, number, number, number, number, number][] = [
    ['violet', 0.22, 0.86, 250, 20, 30, 1.35, 0.2, 22, 14],
    ['blue', 0.16, 0.92, 300, 36, 44, 1.15, 1.5, 26, -10],
    ['gold', 0.1, 0.8, 262, 50, 46, 1.3, 3, 34, 8],
];

const ease = (from: number, to: number, t: number) => {
    const x = Math.min(1, Math.max(0, (t - from) / (to - from)));
    return x * x * (3 - 2 * x);
};

const LINES = BANDS.flatMap(([color, from, to, y0, y1, half, twists, phase, count, sway]) =>
    Array.from({ length: count }, (_, i) => {
        const k = (2 * i) / (count - 1) - 1; // -1 and 1 are the band's edges
        const points = Array.from({ length: 61 }, (_, s) => {
            const t = s / 60;
            const width = Math.sin(2 * Math.PI * twists * t + phase) * 0.8 * k;
            const fold = Math.cos(2 * Math.PI * twists * 0.6 * t + phase) * 0.28 * k * k;
            const y = y0 + (y1 - y0) * ease(from, to, t) + sway * Math.sin(2.2 * Math.PI * t + phase) + half * (width + fold);
            return [t * (W + 40) - 20, y];
        });
        let d = `M${points[0][0].toFixed(0)} ${points[0][1].toFixed(1)}`;
        for (let p = 1; p < points.length - 1; p++) {
            const [x, y] = points[p];
            const [nx, ny] = points[p + 1];
            d += `Q${x.toFixed(1)} ${y.toFixed(1)} ${((x + nx) / 2).toFixed(1)} ${((y + ny) / 2).toFixed(1)}`;
        }
        return { key: `${color}${i}`, color, d, opacity: 0.26 + 0.6 * k ** 4 };
    }),
);

export function Ribbon() {
    return (
        <div className="ribbon" aria-hidden="true">
            <RibbonArt />
        </div>
    );
}

/** The drawing alone, for the default background's sample in Settings → Appearance. */
export function RibbonArt() {
    return (
        <svg className="ribbon-art" width={W} height={H} viewBox={`0 0 ${W} ${H}`} aria-hidden="true">
            {LINES.map((l) => (
                <path key={l.key} className={`is-${l.color}`} d={l.d} strokeOpacity={l.opacity} />
            ))}
        </svg>
    );
}
