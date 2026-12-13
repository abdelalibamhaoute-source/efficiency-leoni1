import React from 'react';

export default function EmptyState({ title = 'Aucune donnée', description = 'Aucun résultat à afficher.' }) {
    return (
        <div className="empty-state-box" role="status">
            <div className="h5 fw-bold mb-2">{title}</div>
            <p className="mb-0">{description}</p>
        </div>
    );
}
