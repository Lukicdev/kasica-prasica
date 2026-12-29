export const categoryColorNames = [
    'rose',
    'orange',
    'amber',
    'yellow',
    'lime',
    'green',
    'teal',
    'sky',
    'blue',
    'violet',
    'fuchsia',
    'pink',
] as const;

export type CategoryColorName = (typeof categoryColorNames)[number];

export const categoryColors: {
    value: CategoryColorName;
    label: string;
    className: string;
    markClassName: string;
}[] = [
    {
        value: 'rose',
        label: 'Rose',
        className: 'bg-rose-200 dark:bg-rose-800',
        markClassName: 'text-rose-500',
    },
    {
        value: 'orange',
        label: 'Orange',
        className: 'bg-orange-200 dark:bg-orange-800',
        markClassName: 'text-orange-500',
    },
    {
        value: 'amber',
        label: 'Amber',
        className: 'bg-amber-200 dark:bg-amber-800',
        markClassName: 'text-amber-500',
    },
    {
        value: 'yellow',
        label: 'Yellow',
        className: 'bg-yellow-200 dark:bg-yellow-800',
        markClassName: 'text-yellow-500',
    },
    {
        value: 'lime',
        label: 'Lime',
        className: 'bg-lime-200 dark:bg-lime-800',
        markClassName: 'text-lime-500',
    },
    {
        value: 'green',
        label: 'Green',
        className: 'bg-green-200 dark:bg-green-800',
        markClassName: 'text-green-500',
    },
    {
        value: 'teal',
        label: 'Teal',
        className: 'bg-teal-200 dark:bg-teal-800',
        markClassName: 'text-teal-500',
    },
    {
        value: 'sky',
        label: 'Sky',
        className: 'bg-sky-200 dark:bg-sky-800',
        markClassName: 'text-sky-500',
    },
    {
        value: 'blue',
        label: 'Blue',
        className: 'bg-blue-200 dark:bg-blue-800',
        markClassName: 'text-blue-500',
    },
    {
        value: 'violet',
        label: 'Violet',
        className: 'bg-violet-200 dark:bg-violet-800',
        markClassName: 'text-violet-500',
    },
    {
        value: 'fuchsia',
        label: 'Fuchsia',
        className: 'bg-fuchsia-200 dark:bg-fuchsia-800',
        markClassName: 'text-fuchsia-500',
    },
    {
        value: 'pink',
        label: 'Pink',
        className: 'bg-pink-200 dark:bg-pink-800',
        markClassName: 'text-pink-500',
    },
];

export function categoryColorClass(
    color: string | null | undefined,
): string | null {
    return (
        categoryColors.find((option) => option.value === color)?.className ??
        null
    );
}

/**
 * The solid color for chart marks, applied as the text color so that shapes
 * can pick it up through currentColor.
 */
export function categoryMarkClass(
    color: string | null | undefined,
): string | null {
    return (
        categoryColors.find((option) => option.value === color)
            ?.markClassName ?? null
    );
}

export function categoryColorLabel(
    color: string | null | undefined,
): string | null {
    return (
        categoryColors.find((option) => option.value === color)?.label ?? null
    );
}
