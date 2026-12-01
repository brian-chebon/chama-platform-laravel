import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { TwoFactorRequiredNotice } from '@/components/two-factor-required-notice';

const page = vi.hoisted(() => ({ props: { twoFactorRequired: true } }));

vi.mock('@inertiajs/react', () => ({ usePage: () => page }));

describe('TwoFactorRequiredNotice', () => {
    beforeEach(() => {
        page.props.twoFactorRequired = true;
    });

    it('tells an official why they must turn on 2FA', () => {
        render(<TwoFactorRequiredNotice />);

        expect(screen.getByRole('alert')).toHaveTextContent(
            'Turn on two-factor authentication',
        );
    });

    it('renders nothing once the requirement is met', () => {
        page.props.twoFactorRequired = false;

        const { container } = render(<TwoFactorRequiredNotice />);

        expect(container).toBeEmptyDOMElement();
    });
});
