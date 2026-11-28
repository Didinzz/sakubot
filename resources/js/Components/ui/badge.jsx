import { cva } from 'class-variance-authority';
import { cn } from '@/lib/utils';

const badgeVariants = cva(
    'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium transition-colors',
    {
        variants: {
            variant: {
                default: 'border-blue-200 bg-blue-50 text-blue-700',
                secondary: 'border-slate-200 bg-slate-50 text-slate-700',
                income: 'border-blue-200 bg-blue-50 text-blue-700',
                expense: 'border-slate-200 bg-slate-100 text-slate-700',
                outline: 'border-slate-200 bg-white text-slate-600',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

export function Badge({ className, variant, ...props }) {
    return (
        <span className={cn(badgeVariants({ variant }), className)} {...props} />
    );
}
