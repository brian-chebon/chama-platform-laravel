import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { DemoBanner } from '@/components/demo-banner';
import { DemoLogins } from '@/components/demo-logins';

const page = vi.hoisted(() => ({ props: { demo: true } }));

vi.mock('@inertiajs/react', () => ({ usePage: () => page }));

describe('DemoBanner', () => {
    beforeEach(() => {
        page.props.demo = true;
    });

    it('says the data is made up in demo mode', () => {
        render(<DemoBanner />);

        expect(screen.getByRole('note')).toHaveTextContent(
            'Every group, person and amount here is made up',
        );
    });

    it('renders nothing outside demo mode', () => {
        page.props.demo = false;

        const { container } = render(<DemoBanner />);

        expect(container).toBeEmptyDOMElement();
    });
});

describe('DemoLogins', () => {
    it('lists each login with its password', () => {
        render(
            <DemoLogins
                logins={[
                    {
                        role: 'treasurer',
                        email: 'demo.treasurer@example.com',
                        password: 'password',
                    },
                    {
                        role: 'member',
                        email: 'demo.member@example.com',
                        password: 'password',
                    },
                ]}
            />,
        );

        expect(
            screen.getByRole('region', { name: 'Try the demo' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('demo.treasurer@example.com / password'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('demo.member@example.com / password'),
        ).toBeInTheDocument();
    });

    it('renders nothing without logins', () => {
        const { container } = render(<DemoLogins logins={[]} />);

        expect(container).toBeEmptyDOMElement();
    });
});
