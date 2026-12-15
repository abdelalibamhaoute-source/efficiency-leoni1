import React, { useState } from 'react';
import { FaFileImport } from 'react-icons/fa';
import api from '../../api/axios';
import AlertMessage from '../common/AlertMessage';

const STATUS = {
    create: { label: 'À créer', className: 'text-bg-success' },
    update: { label: 'À mettre à jour', className: 'text-bg-primary' },
    unchanged: { label: 'Inchangée', className: 'text-bg-secondary' },
    error: { label: 'Erreur', className: 'text-bg-danger' },
};

export default function ProductReferenceImport({ onImported }) {
    const [file, setFile] = useState(null);
    const [inputKey, setInputKey] = useState(0);
    const [analysis, setAnalysis] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const importable = analysis ? analysis.summary.create + analysis.summary.update : 0;

    async function send(url) {
        const data = new FormData();
        data.append('file', file);
        const response = await api.post(url, data);

        return response.data;
    }

    async function handleAnalyze() {
        if (!file) {
            setError('Choisissez un fichier Excel (.xlsx) ou CSV.');

            return;
        }

        setLoading(true);
        setError('');
        setAnalysis(null);

        try {
            setAnalysis(await send('/product-references/import/preview'));
        } catch (err) {
            setError(err.response?.data?.message || 'Analyse impossible. Vérifiez le fichier.');
        } finally {
            setLoading(false);
        }
    }

    async function handleImport() {
        setLoading(true);
        setError('');

        try {
            const result = await send('/product-references/import');
            setAnalysis(null);
            setFile(null);
            setInputKey((key) => key + 1);
            onImported?.(result);
        } catch (err) {
            setError(err.response?.data?.message || 'Import impossible. Réessayez.');
        } finally {
            setLoading(false);
        }
    }

    return (
        <div className="card border-0 shadow-sm mb-4">
            <div className="card-body">
                <h5 className="mb-2 d-flex align-items-center gap-2">
                    <FaFileImport className="text-primary" />
                    <span>Importer des références depuis Excel</span>
                </h5>
                <p className="text-muted small mb-3">
                    Le fichier doit contenir une colonne « référence » et une colonne « temps de gamme ».
                    L’ordre des colonnes n’a pas d’importance.
                </p>

                <AlertMessage type="danger" message={error} />

                <div className="row g-2 align-items-end">
                    <div className="col-md-8">
                        <label htmlFor="reference-import-file" className="form-label">Fichier Excel ou CSV</label>
                        <input
                            key={inputKey}
                            id="reference-import-file"
                            type="file"
                            className="form-control"
                            accept=".xlsx,.csv"
                            onChange={(event) => {
                                setFile(event.target.files?.[0] ?? null);
                                setAnalysis(null);
                            }}
                        />
                    </div>
                    <div className="col-md-4">
                        <button type="button" className="btn btn-outline-primary w-100" onClick={handleAnalyze} disabled={loading || !file}>
                            {loading ? 'Analyse…' : 'Analyser le fichier'}
                        </button>
                    </div>
                </div>

                {analysis && (
                    <div className="mt-4">
                        <p className="small mb-2">
                            Colonnes reconnues : référence = <strong>{analysis.mapping.code}</strong>, temps de gamme = <strong>{analysis.mapping.gamme_time}</strong>
                            {analysis.method === 'contenu' && ' (détection par contenu)'}.
                        </p>

                        <div className="d-flex flex-wrap gap-2 mb-3">
                            {Object.entries(STATUS).map(([key, status]) => (
                                <span key={key} className={`badge ${status.className}`}>
                                    {status.label} : {analysis.summary[key]}
                                </span>
                            ))}
                        </div>

                        <div className="table-responsive" style={{ maxHeight: 320 }}>
                            <table className="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col">Ligne</th>
                                        <th scope="col">Référence</th>
                                        <th scope="col" className="text-end">Temps de gamme</th>
                                        <th scope="col">Statut</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {analysis.rows.map((row) => (
                                        <tr key={row.line}>
                                            <td>{row.line}</td>
                                            <td>{row.code || '—'}</td>
                                            <td className="text-end">{row.gamme_time ?? '—'}</td>
                                            <td>
                                                <span className={`badge ${STATUS[row.status].className}`}>{STATUS[row.status].label}</span>
                                                {row.message && <div className="small text-danger">{row.message}</div>}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {analysis.truncated && (
                            <p className="small text-muted mt-2">Seules les premières lignes sont affichées ; toutes les lignes seront traitées.</p>
                        )}

                        <div className="d-flex justify-content-end mt-3">
                            <button type="button" className="btn btn-primary" onClick={handleImport} disabled={loading || importable === 0}>
                                Importer {importable} référence(s)
                            </button>
                        </div>
                        <p className="small text-muted mt-2 mb-0">
                            Les lignes en erreur sont ignorées. Les références existantes reçoivent le nouveau temps de gamme.
                        </p>
                    </div>
                )}
            </div>
        </div>
    );
}
