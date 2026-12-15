import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../api/axios';
import { downloadFile } from './download';

vi.mock('../api/axios', () => ({
    default: { get: vi.fn() },
}));

describe('downloadFile', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        URL.createObjectURL = vi.fn(() => 'blob:efficience');
        URL.revokeObjectURL = vi.fn();
        HTMLAnchorElement.prototype.click = vi.fn();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.clearAllMocks();
    });

    it('télécharge le fichier reçu avec le nom demandé', async () => {
        const blob = new Blob(['contenu']);
        api.get.mockResolvedValue({ data: blob });

        await downloadFile('/exports/efficiency.xlsx', { date_from: '2026-12-01' }, 'efficience.xlsx');

        expect(api.get).toHaveBeenCalledWith('/exports/efficiency.xlsx', {
            params: { date_from: '2026-12-01' },
            responseType: 'blob',
        });
        expect(URL.createObjectURL).toHaveBeenCalledWith(blob);
        expect(HTMLAnchorElement.prototype.click).toHaveBeenCalledTimes(1);

        vi.runAllTimers();
        expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:efficience');
    });
});
