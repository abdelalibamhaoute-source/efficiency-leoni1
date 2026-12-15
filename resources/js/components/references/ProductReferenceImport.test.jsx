import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../../api/axios';
import ProductReferenceImport from './ProductReferenceImport';

vi.mock('../../api/axios', () => ({
    default: { post: vi.fn() },
}));

describe('ProductReferenceImport', () => {
    beforeEach(() => {
        vi.mocked(api.post).mockReset();
    });

    it('analyse le fichier et propose l’import des références valides', async () => {
        vi.mocked(api.post).mockResolvedValue({
            data: {
                mapping: { code: 'Référence', gamme_time: 'Temps de gamme' },
                method: 'en-tête',
                summary: { total: 2, create: 1, update: 0, unchanged: 0, error: 1 },
                rows: [
                    { line: 2, code: 'REF-001', gamme_time: 12.5, status: 'create', message: null },
                    { line: 3, code: '', gamme_time: 5, status: 'error', message: 'Référence manquante' },
                ],
                truncated: false,
            },
        });

        render(<ProductReferenceImport onImported={() => {}} />);

        const file = new File(['x'], 'references.xlsx', {
            type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        });
        fireEvent.change(screen.getByLabelText('Fichier Excel ou CSV'), { target: { files: [file] } });
        fireEvent.click(screen.getByRole('button', { name: 'Analyser le fichier' }));

        expect(await screen.findByText('Importer 1 référence(s)')).toBeEnabled();
        expect(screen.getByText('Référence manquante')).toBeInTheDocument();
        expect(api.post).toHaveBeenCalledWith('/product-references/import/preview', expect.any(FormData));
    });
});
