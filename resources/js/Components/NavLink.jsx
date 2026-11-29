import { Link } from '@inertiajs/react';

export default function NavLink({
    active = false,
    className = '',
    children,
    ...props
}) {
    return (
        <Link
            {...props}
            aria-current={active ? 'page' : undefined}
            className={
                'inline-flex items-center gap-2 border-b-2 px-1 pt-1 text-sm font-medium leading-5 transition duration-150 ease-in-out focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 ' +
                (active
                    ? 'border-blue-600 text-blue-700 focus:border-blue-700'
                    : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800 focus:border-slate-300 focus:text-slate-800') +
                ' ' +
                className
            }
        >
            {children}
        </Link>
    );
}
