export type BarSeries = {
    /** Shown in the legend and the table. */
    name: string;
    /** A Tailwind fill class, such as `fill-chart-1`. */
    fill: string;
};

export type BarPoint = {
    label: string;
    /** One value per series, in minor units (cents). Negative values are drawn as zero. */
    values: number[];
    /** What the table shows for each value, already formatted by the server. */
    formatted: string[];
};

type Props = {
    title: string;
    series: BarSeries[];
    points: BarPoint[];
    /** Caption for the table version, which screen readers and people who prefer numbers can open. */
    tableCaption: string;
    showTable: string;
    /** The heading of the table's first column (the point labels). */
    rowHeader: string;
};

const WIDTH = 640;
const HEIGHT = 200;
const GAP = 6;

/**
 * Stacked bars in plain SVG: no chart library, nothing inline for the CSP to refuse, and the same numbers as a table
 * under "Show the numbers". Scales to its container; the bars share one axis starting at zero.
 */
export function BarChart({
    title,
    series,
    points,
    tableCaption,
    showTable,
    rowHeader,
}: Props) {
    const totals = points.map((p) =>
        p.values.reduce((sum, v) => sum + Math.max(0, v), 0),
    );
    const max = Math.max(1, ...totals);
    const slot = points.length > 0 ? WIDTH / points.length : WIDTH;
    const barWidth = Math.max(4, slot - GAP);

    return (
        <figure className="space-y-3">
            <svg
                viewBox={`0 0 ${WIDTH} ${HEIGHT + 24}`}
                className="h-auto w-full"
                role="img"
                aria-label={title}
                data-test="bar-chart"
            >
                <line
                    x1={0}
                    x2={WIDTH}
                    y1={HEIGHT}
                    y2={HEIGHT}
                    className="stroke-border"
                />
                {points.map((point, i) => {
                    let top = HEIGHT;

                    return (
                        <g key={point.label}>
                            {point.values.map((value, s) => {
                                const height =
                                    (Math.max(0, value) / max) * (HEIGHT - 8);
                                top -= height;

                                return (
                                    <rect
                                        key={series[s]?.name ?? s}
                                        x={i * slot + GAP / 2}
                                        y={top}
                                        width={barWidth}
                                        height={height}
                                        rx={2}
                                        className={series[s]?.fill}
                                    >
                                        <title>
                                            {`${point.label}, ${series[s]?.name ?? ''}: ${point.formatted[s] ?? ''}`}
                                        </title>
                                    </rect>
                                );
                            })}
                            <text
                                x={i * slot + slot / 2}
                                y={HEIGHT + 16}
                                textAnchor="middle"
                                className="fill-muted-foreground text-[11px]"
                            >
                                {point.label.split(' ')[0]}
                            </text>
                        </g>
                    );
                })}
            </svg>
            <figcaption className="flex flex-wrap gap-4 text-sm text-muted-foreground">
                {series.map((s) => (
                    <span key={s.name} className="flex items-center gap-2">
                        <svg viewBox="0 0 10 10" className="size-3" aria-hidden>
                            <rect
                                width={10}
                                height={10}
                                rx={2}
                                className={s.fill}
                            />
                        </svg>
                        {s.name}
                    </span>
                ))}
            </figcaption>
            <details className="text-sm">
                <summary className="cursor-pointer text-muted-foreground">
                    {showTable}
                </summary>
                <table className="mt-2 w-full">
                    <caption className="sr-only">{tableCaption}</caption>
                    <thead className="text-left text-muted-foreground">
                        <tr>
                            <th className="py-1 font-medium" scope="col">
                                {rowHeader}
                            </th>
                            {series.map((s) => (
                                <th
                                    key={s.name}
                                    className="py-1 text-right font-medium"
                                    scope="col"
                                >
                                    {s.name}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {points.map((point) => (
                            <tr key={point.label} className="border-t">
                                <th
                                    className="py-1 text-left font-normal"
                                    scope="row"
                                >
                                    {point.label}
                                </th>
                                {point.formatted.map((value, s) => (
                                    <td
                                        key={series[s]?.name ?? s}
                                        className="py-1 text-right"
                                    >
                                        {value}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </details>
        </figure>
    );
}
