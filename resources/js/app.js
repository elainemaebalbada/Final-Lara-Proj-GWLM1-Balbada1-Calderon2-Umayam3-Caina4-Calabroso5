import './bootstrap';

import workspace from './workspace';
import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Alpine = Alpine;
window.Chart = Chart;

Chart.defaults.font.family = 'Inter, sans-serif';
Chart.defaults.color = '#64748b';
Chart.defaults.borderColor = '#e2e8f0';

window.Aquora = {
    colors: {
        primary: '#134e4a',
        secondary: '#0d9488',
        accent: '#14b8a6',
        light: '#99f6e4',
        success: '#059669',
        warning: '#d97706',
        danger: '#dc2626',
        neutral: '#64748b',
    },
};

function initializeDashboardCharts() {
    const canvas = document.getElementById(
        'employee-distribution-chart'
    );

    if (!canvas || Chart.getChart(canvas)) {
        return;
    }

    const labels = JSON.parse(canvas.dataset.labels);
    const values = JSON.parse(canvas.dataset.values);

    new Chart(canvas, {
        type: 'doughnut',

        data: {
            labels,

            datasets: [{
                data: values,
                backgroundColor: [
                    '#134e4a',
                    '#0d9488',
                    '#14b8a6',
                    '#99f6e4',
                ],
                borderColor: '#ffffff',
                borderWidth: 2,
                hoverOffset: 3,
            }],
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '74%',

            plugins: {
                legend: {
                    display: false,
                    labels: {
                        usePointStyle: true,
                        padding: 16,
                    },
                },
            },
        },
    });
}

Alpine.data('aquoraWorkspace', workspace);
Alpine.start();

if (document.readyState === 'loading') {
    document.addEventListener(
        'DOMContentLoaded',
        initializeDashboardCharts
    );
} else {
    initializeDashboardCharts();
}
