import React from 'react';
import { KPI_GRADIENTS } from '../../theme/brand';

export default function KpiCard({ title, value, subtitle, accent = 'primary' }) {
    return (
        <div
            className="card kpi-card h-100"
            style={{ background: KPI_GRADIENTS[accent] || KPI_GRADIENTS.primary }}
        >
            <div className="card-body">
                <div className="kpi-card-title">{title}</div>
                <div className="kpi-card-value">{value}</div>
                <div className="kpi-card-subtitle">{subtitle}</div>
            </div>
        </div>
    );
}
