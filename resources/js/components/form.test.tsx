import { describe, it, expect, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Field, Input, Select, Textarea, Checkbox, FormGrid } from './form';

/**
 * These assertions are the reason the primitives exist.
 *
 * The feature tree had 277 `<label>` elements against 10 `htmlFor`, spread over six incompatible
 * local `Field` implementations — some accepted an error, some passed `htmlFor`, some did neither.
 * Association cannot be forgotten here without abandoning the component altogether.
 */
describe('Field', () => {
    it('associates the label with its control, so clicking the label focuses it', async () => {
        render(<Input label="Student name" />);

        await userEvent.click(screen.getByText('Student name'));

        expect(screen.getByLabelText('Student name')).toHaveFocus();
    });

    it('marks a required field for screen readers as well as sighted users', () => {
        render(<Input label="Roll" required />);

        // The asterisk is decorative; the word is what gets announced.
        expect(screen.getByText('(required)')).toBeInTheDocument();
    });

    it('wires an error to the control via aria-invalid and aria-describedby', () => {
        render(<Input label="Email" error="That address is already in use." />);

        const input = screen.getByLabelText('Email');
        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveAccessibleDescription('That address is already in use.');
    });

    it('takes the first message when the API returns an array of them', () => {
        render(<Input label="Email" error={['Must be an email.', 'Already taken.']} />);

        expect(screen.getByText('Must be an email.')).toBeInTheDocument();
        expect(screen.queryByText('Already taken.')).not.toBeInTheDocument();
    });

    it('describes the control with its hint when there is no error', () => {
        render(<Input label="Mobile" hint="Include the country code." />);

        expect(screen.getByLabelText('Mobile')).toHaveAccessibleDescription('Include the country code.');
    });

    it('shows the error instead of the hint when both are present', () => {
        render(<Input label="Mobile" hint="Include the country code." error="Too short." />);

        expect(screen.getByLabelText('Mobile')).toHaveAccessibleDescription('Too short.');
    });

    it('gives every instance its own id, so two fields on a page cannot collide', () => {
        render(<><Input label="First" /><Input label="Second" /></>);

        expect(screen.getByLabelText('First').id).not.toBe(screen.getByLabelText('Second').id);
    });

    it('accepts a plain node for a control that owns its own id', () => {
        render(<Field label="Custom">{<span data-testid="custom" />}</Field>);

        expect(screen.getByTestId('custom')).toBeInTheDocument();
    });
});

describe('controls', () => {
    it('Select associates its label and reports changes', async () => {
        const onChange = vi.fn();
        render(
            <Select label="Class" onChange={onChange} defaultValue="">
                <option value="">Choose</option>
                <option value="6">Six</option>
            </Select>,
        );

        await userEvent.selectOptions(screen.getByLabelText('Class'), '6');
        expect(onChange).toHaveBeenCalled();
    });

    it('Textarea associates its label', () => {
        render(<Textarea label="Remarks" />);
        expect(screen.getByLabelText('Remarks')).toBeInTheDocument();
    });

    it('Checkbox toggles from a click on its label text', async () => {
        const onChange = vi.fn();
        render(<Checkbox label="Email an invitation link" onChange={onChange} />);

        await userEvent.click(screen.getByText('Email an invitation link'));
        expect(onChange).toHaveBeenCalled();
    });
});

describe('FormGrid', () => {
    it('always starts at one column and widens — a fixed grid is what squeezed forms on a phone', () => {
        const { container } = render(<FormGrid cols={4}><div /></FormGrid>);

        const classes = container.firstElementChild!.className;
        expect(classes).toContain('grid-cols-1');
        expect(classes).toContain('sm:grid-cols-2');
        expect(classes).toContain('lg:grid-cols-4');
    });
});
