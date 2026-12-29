const withCentavos = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const whole = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });

export const formatPeso = (value: number): string =>
    `₱${withCentavos.format(value)}`;

export const formatPesoWhole = (value: number): string =>
    `₱${whole.format(value)}`;

export const formatNumber = (value: number): string => whole.format(value);

/** ₱1.32M, ₱500K */
export const formatPesoCompact = (value: number): string => {
    if (value >= 1_000_000) {
        return `₱${Number((value / 1_000_000).toFixed(2))}M`;
    }

    return value >= 1_000
        ? `₱${Math.round(value / 1_000)}K`
        : formatPesoWhole(value);
};
