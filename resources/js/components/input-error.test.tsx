import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vite-plus/test';
import InputError from '@/components/input-error';

describe('InputError', () => {
    it('shows the message', () => {
        render(<InputError message="The phone number is invalid." />);

        expect(
            screen.getByText('The phone number is invalid.'),
        ).toBeInTheDocument();
    });

    it('renders nothing without a message', () => {
        const { container } = render(<InputError />);

        expect(container).toBeEmptyDOMElement();
    });

    it('merges a custom class with the error styles', () => {
        render(<InputError message="Required." className="mt-2" />);

        const error = screen.getByText('Required.');
        expect(error).toHaveClass('mt-2');
        expect(error).toHaveClass('text-red-600');
    });
});
