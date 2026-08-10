import { useId, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';

/**
 * The form primitives the feature code never had.
 *
 * `components/ui.tsx` was 93 lines against 32,000 lines of features, exporting Card, Badge and
 * Button and nothing else. The gap produced 245 raw `<input>`s, 177 raw `<select>`s, **six**
 * incompatible local re-implementations of `Field`, 277 labels against 10 `htmlFor`, and 147 fixed
 * `grid-cols-N` that never collapse on a phone. Each of those is fixable 146 times, or once.
 *
 * Three things are therefore baked in rather than left to the caller:
 *
 *  - **Label association.** `<Field>` generates an id with `useId()` and passes it down, so the
 *    label is always clickable and always announced with its control. It cannot be forgotten,
 *    because forgetting it would mean not using `<Field>` at all.
 *  - **Error wiring.** `aria-invalid` and `aria-describedby` are set from the same `error` prop
 *    that renders the message, so screen readers and sighted users learn the same thing.
 *  - **Responsive by default.** `<FormGrid>` starts at one column and widens; the old fixed grids
 *    squeezed a four-column admission form into 80px-wide fields at 390px.
 */

const controlBase =
    'w-full rounded-xl border bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none ' +
    'placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25 ' +
    'disabled:cursor-not-allowed disabled:opacity-60';

const controlBorder = (invalid: boolean) => (invalid ? 'border-rose-400' : 'border-border-strong');

interface FieldRenderProps {
    id: string;
    'aria-invalid': boolean | undefined;
    'aria-describedby': string | undefined;
}

/**
 * Label + control + hint/error, wired together.
 *
 * `children` may be a node (for a control that already knows its own id) or a render function
 * receiving the generated id and ARIA attributes — which is how `<Input>`, `<Select>` and
 * `<Textarea>` below get theirs without the caller passing anything.
 */
export function Field({
    label, error, hint, required, className, children,
}: {
    label?: string;
    error?: string | string[];
    hint?: string;
    required?: boolean;
    className?: string;
    children: ReactNode | ((props: FieldRenderProps) => ReactNode);
}) {
    const id = useId();
    const message = Array.isArray(error) ? error[0] : error;
    const describedBy = message ? `${id}-error` : hint ? `${id}-hint` : undefined;

    const rendered = typeof children === 'function'
        ? children({ id, 'aria-invalid': message ? true : undefined, 'aria-describedby': describedBy })
        : children;

    return (
        <div className={className}>
            {label && (
                <label htmlFor={id} className="mb-1.5 block text-[13px] font-medium text-fg">
                    {label}
                    {required && <span className="text-rose-500" aria-hidden> *</span>}
                    {required && <span className="sr-only"> (required)</span>}
                </label>
            )}
            {rendered}
            {message
                ? <p id={`${id}-error`} className="mt-1.5 text-[12px] text-rose-500">{message}</p>
                : hint
                    ? <p id={`${id}-hint`} className="mt-1.5 text-[12px] text-faint">{hint}</p>
                    : null}
        </div>
    );
}

type ControlProps<T> = Omit<T, 'id' | 'className'> & {
    label?: string;
    error?: string | string[];
    hint?: string;
    required?: boolean;
    className?: string;
    inputClassName?: string;
};

export function Input({
    label, error, hint, required, className, inputClassName, ...rest
}: ControlProps<InputHTMLAttributes<HTMLInputElement>>) {
    return (
        <Field label={label} error={error} hint={hint} required={required} className={className}>
            {(field) => (
                <input {...field} {...rest} className={cn(controlBase, controlBorder(!!error), inputClassName)} />
            )}
        </Field>
    );
}

export function Select({
    label, error, hint, required, className, inputClassName, children, ...rest
}: ControlProps<SelectHTMLAttributes<HTMLSelectElement>>) {
    return (
        <Field label={label} error={error} hint={hint} required={required} className={className}>
            {(field) => (
                <select {...field} {...rest} className={cn(controlBase, controlBorder(!!error), inputClassName)}>
                    {children}
                </select>
            )}
        </Field>
    );
}

export function Textarea({
    label, error, hint, required, className, inputClassName, rows = 4, ...rest
}: ControlProps<TextareaHTMLAttributes<HTMLTextAreaElement>>) {
    return (
        <Field label={label} error={error} hint={hint} required={required} className={className}>
            {(field) => (
                <textarea {...field} {...rest} rows={rows} className={cn(controlBase, controlBorder(!!error), inputClassName)} />
            )}
        </Field>
    );
}

/** A checkbox with its label beside it, and an optional explanation underneath. */
export function Checkbox({
    label, hint, className, ...rest
}: Omit<InputHTMLAttributes<HTMLInputElement>, 'type' | 'id' | 'className'> & {
    label: ReactNode;
    hint?: ReactNode;
    className?: string;
}) {
    const id = useId();

    return (
        <label htmlFor={id} className={cn('flex cursor-pointer select-none items-start gap-2.5', className)}>
            <input
                id={id}
                type="checkbox"
                {...rest}
                className="mt-0.5 h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-2 focus:ring-brand-500/25"
            />
            <span className="text-[13.5px] text-fg">
                {label}
                {hint && <span className="mt-0.5 block text-[12px] font-normal text-faint">{hint}</span>}
            </span>
        </label>
    );
}

/**
 * A form grid that collapses.
 *
 * `cols` is the *widest* layout; it always starts at one column and steps up. The classes are
 * written out rather than interpolated because Tailwind scans source text — a template string like
 * `lg:grid-cols-${cols}` produces no CSS at all.
 */
export function FormGrid({
    cols = 2, className, children,
}: {
    cols?: 2 | 3 | 4;
    className?: string;
    children: ReactNode;
}) {
    const widths = {
        2: 'grid-cols-1 sm:grid-cols-2',
        3: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3',
        4: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
    } as const;

    return <div className={cn('grid gap-4', widths[cols], className)}>{children}</div>;
}
