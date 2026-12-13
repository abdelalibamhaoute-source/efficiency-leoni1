import React from 'react';

/**
 * Pagination compacte : précédent / suivant et au plus 5 numéros autour de la page courante.
 */
export default function Pagination({ currentPage = 1, lastPage = 1, onPageChange }) {
    if (lastPage <= 1) {
        return null;
    }

    const start = Math.max(1, currentPage - 2);
    const end = Math.min(lastPage, currentPage + 2);
    const pages = [];

    for (let page = start; page <= end; page += 1) {
        pages.push(page);
    }

    return (
        <nav aria-label="Pagination" className="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
            <span className="text-muted small">
                Page {currentPage} sur {lastPage}
            </span>

            <ul className="pagination pagination-sm mb-0">
                <li className={`page-item ${currentPage === 1 ? 'disabled' : ''}`}>
                    <button type="button" className="page-link" onClick={() => onPageChange(currentPage - 1)} disabled={currentPage === 1}>
                        Précédent
                    </button>
                </li>

                {pages.map((page) => (
                    <li key={page} className={`page-item ${page === currentPage ? 'active' : ''}`}>
                        <button
                            type="button"
                            className="page-link"
                            aria-current={page === currentPage ? 'page' : undefined}
                            onClick={() => onPageChange(page)}
                        >
                            {page}
                        </button>
                    </li>
                ))}

                <li className={`page-item ${currentPage === lastPage ? 'disabled' : ''}`}>
                    <button type="button" className="page-link" onClick={() => onPageChange(currentPage + 1)} disabled={currentPage === lastPage}>
                        Suivant
                    </button>
                </li>
            </ul>
        </nav>
    );
}
