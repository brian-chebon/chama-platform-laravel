// Vitest setup: jest-dom matchers (toBeInTheDocument, toHaveClass, ...) and DOM cleanup between tests.
import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vite-plus/test';

afterEach(() => {
    cleanup();
});
