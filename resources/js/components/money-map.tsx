import { useId } from 'react';
import {
    Sankey,
    type SankeyLinkProps,
    type SankeyNodeProps,
    type TooltipContentProps,
    useChartWidth,
} from 'recharts';
import { MoneyAmount } from '@/components/money-amount';
import { ChartContainer, ChartTooltip } from '@/components/ui/chart';
import { useIsMobile } from '@/hooks/use-mobile';
import { categoryMarkClass } from '@/lib/category-colors';
import { cn } from '@/lib/utils';
import type { InsightsMoneyMap, InsightsMoneyMapRow } from '@/types/insights';
import type { OverviewFigure } from '@/types/overview';

const nodeWidth = 12;
const labelGap = 8;
const totalLabelHeight = 40;

type MapNode = {
    name: string;
    side: 'source' | 'total' | 'use';
    amount: OverviewFigure;
    share: number | null;
    tone: string;
};

function rowTone(row: InsightsMoneyMapRow): string {
    if (row.kind === 'left_over') {
        return 'text-success';
    }

    if (row.kind === 'shortfall') {
        return 'text-destructive';
    }

    return categoryMarkClass(row.color) ?? 'text-muted-foreground';
}

function mapNode(row: InsightsMoneyMapRow, side: 'source' | 'use'): MapNode {
    return {
        name: row.name,
        side,
        amount: row.amount,
        share: row.share,
        tone: rowTone(row),
    };
}

/** Sources flow into one total, which flows out to every use. */
function sankeyData(map: InsightsMoneyMap) {
    const total = map.sources.length;

    return {
        nodes: [
            ...map.sources.map((row) => mapNode(row, 'source')),
            {
                name: 'Cash flow',
                side: 'total',
                amount: map.total,
                share: null,
                tone: 'text-chart-1',
            } satisfies MapNode,
            ...map.uses.map((row) => mapNode(row, 'use')),
        ],
        links: [
            ...map.sources.map((row, index) => ({
                source: index,
                target: total,
                value: Number(row.amount.base_amount),
            })),
            ...map.uses.map((row, index) => ({
                source: total,
                target: total + 1 + index,
                value: Number(row.amount.base_amount),
            })),
        ],
    };
}

export function MoneyMap({ map }: { map: InsightsMoneyMap }) {
    const isMobile = useIsMobile();
    const gradientId = useId();

    if (map.sources.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No income or spending in this period.
            </p>
        );
    }

    // Padding fits a label, so even the thinnest neighbours never collide.
    const nodePadding = isMobile ? 34 : 22;
    const rows = Math.max(map.sources.length, map.uses.length);
    const height = totalLabelHeight + 260 + (rows - 1) * nodePadding;

    return (
        <>
            <ChartContainer
                config={{}}
                className="aspect-auto w-full"
                style={{ height }}
                initialDimension={{ width: 320, height }}
                aria-hidden
            >
                <Sankey
                    data={sankeyData(map)}
                    nodeWidth={nodeWidth}
                    nodePadding={nodePadding}
                    sort={false}
                    margin={{
                        top: totalLabelHeight,
                        right: 0,
                        bottom: 16,
                        left: 0,
                    }}
                    node={(props: SankeyNodeProps) => (
                        <FlowNode {...props} compact={isMobile} />
                    )}
                    link={(props: SankeyLinkProps) => (
                        <FlowLink {...props} gradientId={gradientId} />
                    )}
                >
                    <ChartTooltip content={FlowTooltip} />
                </Sankey>
            </ChartContainer>
            <MoneyMapTable map={map} />
        </>
    );
}

function FlowNode({
    x,
    y,
    width,
    height,
    payload,
    compact,
}: SankeyNodeProps & { compact: boolean }) {
    const node = payload as unknown as MapNode;

    return (
        <g data-test="money-map-node">
            <rect
                x={x}
                y={y}
                width={width}
                height={Math.max(height, 1.5)}
                rx={Math.min(3, height / 2)}
                className={cn('fill-current', node.tone)}
            />
            <FlowLabel
                node={node}
                x={x}
                y={y}
                width={width}
                height={height}
                compact={compact}
            />
        </g>
    );
}

function FlowLabel({
    node,
    x,
    y,
    width,
    height,
    compact,
}: {
    node: MapNode;
    x: number;
    y: number;
    width: number;
    height: number;
    compact: boolean;
}) {
    const chartWidth = useChartWidth() ?? 0;

    if (node.side === 'total') {
        const labelWidth = compact ? 112 : 200;

        return (
            <foreignObject
                x={x + width / 2 - labelWidth / 2}
                y={y - totalLabelHeight}
                width={labelWidth}
                height={totalLabelHeight}
                className="pointer-events-none"
            >
                <div className="flex h-full flex-col items-center justify-center text-xs leading-tight">
                    <span className="font-medium text-foreground">
                        {node.name}
                    </span>
                    <span className="text-muted-foreground tabular-nums">
                        {node.amount.formatted}
                    </span>
                </div>
            </foreignObject>
        );
    }

    // Stops short of the total in the middle, whatever the chart's width.
    const labelWidth = Math.max(
        0,
        Math.min(260, chartWidth / 2 - nodeWidth * 1.5 - labelGap * 2),
    );
    const labelHeight = compact ? 32 : 20;
    const isSource = node.side === 'source';

    return (
        <foreignObject
            x={isSource ? x + width + labelGap : x - labelGap - labelWidth}
            y={y + height / 2 - labelHeight / 2}
            width={labelWidth}
            height={labelHeight}
            className="pointer-events-none"
        >
            <div
                className={cn(
                    'flex h-full text-xs leading-tight',
                    compact ? 'flex-col justify-center' : 'items-center gap-2',
                    !isSource && (compact ? 'items-end' : 'justify-end'),
                )}
            >
                <span className="max-w-full truncate font-medium text-foreground">
                    {node.name}
                </span>
                <span className="shrink-0 text-muted-foreground tabular-nums">
                    {node.amount.formatted}
                </span>
            </div>
        </foreignObject>
    );
}

function FlowLink({
    sourceX,
    targetX,
    sourceY,
    targetY,
    sourceControlX,
    targetControlX,
    linkWidth,
    index,
    payload,
    gradientId,
}: SankeyLinkProps & { gradientId: string }) {
    const source = payload.source as unknown as MapNode;
    const target = payload.target as unknown as MapNode;
    const id = `${gradientId}-${index}`;
    const half = Math.max(linkWidth, 1) / 2;

    return (
        <g className="group" data-test="money-map-link">
            <defs>
                {/* Pinned to the chart so a perfectly flat link still paints. */}
                <linearGradient
                    id={id}
                    gradientUnits="userSpaceOnUse"
                    x1={sourceX}
                    x2={targetX}
                >
                    <stop
                        offset="0%"
                        stopColor="currentColor"
                        className={source.tone}
                    />
                    <stop
                        offset="100%"
                        stopColor="currentColor"
                        className={target.tone}
                    />
                </linearGradient>
            </defs>
            <path
                d={`M${sourceX},${sourceY - half}
                    C${sourceControlX},${sourceY - half} ${targetControlX},${targetY - half} ${targetX},${targetY - half}
                    L${targetX},${targetY + half}
                    C${targetControlX},${targetY + half} ${sourceControlX},${sourceY + half} ${sourceX},${sourceY + half}
                    Z`}
                fill={`url(#${id})`}
                className="opacity-20 transition-opacity group-hover:opacity-40"
            />
        </g>
    );
}

/** A link stands for the source or use at its outer end. */
function hoveredNode(payload: unknown): MapNode | null {
    if (typeof payload !== 'object' || payload === null) {
        return null;
    }

    if ('source' in payload && 'target' in payload) {
        const source = payload.source as MapNode;

        return source.side === 'source' ? source : (payload.target as MapNode);
    }

    return 'side' in payload ? (payload as MapNode) : null;
}

function FlowTooltip({ active, payload }: TooltipContentProps) {
    // Sankey wraps the hovered node or link in an entry of its own.
    const node = hoveredNode(payload?.[0]?.payload?.payload);

    if (!active || !node) {
        return null;
    }

    return (
        <div className="grid gap-1 rounded-lg border border-border/50 bg-background px-2.5 py-1.5 text-xs shadow-xl">
            <span className="flex items-center gap-2 font-medium">
                <span
                    className={cn('size-2.5 rounded-xs bg-current', node.tone)}
                />
                {node.name}
            </span>
            <MoneyAmount
                formatted={node.amount.formatted}
                originalFormatted={node.amount.original_formatted}
                className="font-medium tabular-nums"
            />
            {node.share === null ? null : (
                <span className="text-muted-foreground">
                    {shareLabel(node.share)} of cash flow
                </span>
            )}
        </div>
    );
}

function shareLabel(share: number): string {
    return share === 0 ? '<1%' : `${share}%`;
}

function MoneyMapTable({ map }: { map: InsightsMoneyMap }) {
    return (
        <table className="sr-only">
            <caption>Money map, {map.total.formatted} in total</caption>
            <thead>
                <tr>
                    <th scope="col">Direction</th>
                    <th scope="col">Name</th>
                    <th scope="col">Amount</th>
                    <th scope="col">Share</th>
                </tr>
            </thead>
            <tbody>
                {[
                    { label: 'In', rows: map.sources },
                    { label: 'Out', rows: map.uses },
                ].flatMap(({ label, rows }) =>
                    rows.map((row) => (
                        <tr key={row.key}>
                            <td>{label}</td>
                            <th scope="row">{row.name}</th>
                            <td>{row.amount.formatted}</td>
                            <td>{shareLabel(row.share)}</td>
                        </tr>
                    )),
                )}
            </tbody>
        </table>
    );
}
