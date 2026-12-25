{{-- resources/views/livewire/dashboard/accession-chart.blade.php --}}
@php
    $chartSeries = $chartData['series'] ?? [];
    $chartCategories = $chartData['categories'] ?? [];
    $chartHash = md5(json_encode([$chartCategories, $chartSeries]));
@endphp

<div
    wire:key="accession-chart-{{ $chartHash }}"
    class="bg-surface-card rounded-2xl border border-surface-border shadow-xs p-4 sm:p-5 space-y-4"
>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-content-heading">Accessions by Asset Type</h2>
            <p class="text-xs text-content-body">Distribution of holdings across formats</p>
        </div>
        <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-brand-tint-light text-brand-primary self-start sm:self-auto tabular-nums">
            {{ number_format(array_sum($chartSeries)) }} Total
        </span>
    </div>

    @if (empty($chartSeries))
        <div class="h-[280px] rounded-xl bg-surface-canvas border border-dashed border-surface-border flex flex-col items-center justify-center text-center px-4">
            <p class="text-xs font-semibold text-content-heading">No accession holdings yet</p>
            <p class="text-[11px] text-content-muted mt-1">Chart data will appear once cataloged accessions are recorded.</p>
        </div>
    @else
        <div
            wire:ignore
            x-data="{
                chart: null,
                payload: @js([
                    'categories' => $chartCategories,
                    'series' => $chartSeries,
                ]),
                computedHeight(data) {
                    const count = Array.isArray(data?.categories) ? data.categories.length : 0;
                    return Math.max(280, count * 56);
                },
                buildOptions(data) {
                    return {
                        chart: {
                            type: 'bar',
                            height: this.computedHeight(data),
                            toolbar: { show: false },
                            fontFamily: 'inherit',
                            background: 'transparent',
                            animations: { enabled: false },
                            redrawOnParentResize: true,
                            redrawOnWindowResize: true,
                        },
                        theme: { mode: 'light' },
                        plotOptions: {
                            bar: {
                                borderRadius: 6,
                                horizontal: true,
                                barHeight: '62%',
                                distributed: false,
                                dataLabels: { position: 'center' },
                            },
                        },
                        colors: ['#4D9EFF'],
                        fill: { opacity: 1 },
                        states: {
                            hover: { filter: { type: 'none' } },
                            active: { filter: { type: 'none' } },
                        },
                        dataLabels: {
                            enabled: true,
                            textAnchor: 'middle',
                            style: {
                                fontSize: '12px',
                                fontWeight: '700',
                                colors: ['#FFFFFF'],
                            },
                            formatter: (val) => (val ? Number(val).toLocaleString() : '0'),
                            dropShadow: {
                                enabled: true,
                                top: 1,
                                left: 0,
                                blur: 2,
                                color: '#1E293B',
                                opacity: 0.35,
                            },
                        },
                        legend: { show: false },
                        series: [{ name: 'Total Items', data: data?.series || [] }],
                        xaxis: {
                            categories: data?.categories || [],
                            labels: {
                                style: {
                                    colors: '#64748B',
                                    fontSize: '11px',
                                },
                            },
                        },
                        yaxis: {
                            labels: {
                                minWidth: 110,
                                maxWidth: 180,
                                style: {
                                    colors: ['#1E293B'],
                                    fontSize: '12px',
                                    fontWeight: 600,
                                },
                            },
                        },
                        grid: {
                            borderColor: '#E6EEF7',
                            strokeDashArray: 4,
                        },
                        tooltip: {
                            enabled: true,
                            shared: false,
                            intersect: true,
                            followCursor: false,
                            theme: 'light',
                            y: {
                                formatter: (val) => (val || 0).toLocaleString() + ' Items',
                            },
                        },
                    };
                },
                mountChart(attempts = 0) {
                    const container = this.$refs.barChartCanvas;
                    if (!container) return;

                    if (typeof ApexCharts === 'undefined') {
                        if (attempts < 30) {
                            setTimeout(() => this.mountChart(attempts + 1), 100);
                        }
                        return;
                    }

                    if (this.chart) {
                        this.chart.destroy();
                        this.chart = null;
                    }

                    this.chart = new ApexCharts(container, this.buildOptions(this.payload));
                    this.chart.render();
                },
                init() {
                    this.mountChart();
                },
                destroy() {
                    this.chart?.destroy();
                    this.chart = null;
                },
            }"
            x-on:livewire:navigating.window="destroy()"
            class="accession-chart-canvas max-h-[300px] overflow-y-auto overflow-x-hidden pr-1 rounded-xl"
        >
            <div x-ref="barChartCanvas"></div>
        </div>
    @endif
</div>
