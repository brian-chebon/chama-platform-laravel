export type DemoLogin = {
    role: string;
    email: string;
    password: string;
};

/**
 * The shared demo logins, listed on the login page while the server runs in demo mode (SPEC §25).
 */
export function DemoLogins({ logins }: { logins: DemoLogin[] }) {
    if (logins.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="demo-logins-heading"
            className="rounded-md border p-4 text-sm"
        >
            <h2 id="demo-logins-heading" className="font-medium">
                Try the demo
            </h2>
            <p className="mt-1 text-muted-foreground">
                Sign in to the sandbox group as its treasurer or as a member.
            </p>
            <dl className="mt-3 grid gap-2">
                {logins.map((login) => (
                    <div key={login.email}>
                        <dt className="capitalize">{login.role}</dt>
                        <dd className="font-mono text-xs break-all">
                            {login.email} / {login.password}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
