import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vitest';

// Démonte les composants (et les fenêtres portées vers document.body) entre chaque test.
afterEach(() => {
    cleanup();
});
