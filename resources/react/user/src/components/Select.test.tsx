import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { Select } from './Select';

afterEach(cleanup);
const options = [
  { value: 'epc', label: 'Popularity' },
  { value: 'reward_usd', label: 'Highest reward' },
  { value: 'conversion_time', label: 'Fastest' },
];

describe('Select', () => {
  it('opens on click and picks an option', () => {
    const onChange = vi.fn();
    render(<Select label="Sort" value="epc" options={options} onChange={onChange} />);
    const box = screen.getByRole('combobox', { name: 'Sort' });
    expect(box.textContent).toContain('Popularity');
    fireEvent.click(box);
    expect(box.getAttribute('aria-expanded')).toBe('true');
    expect(screen.getByRole('option', { name: 'Popularity' }).getAttribute('aria-selected')).toBe('true');
    fireEvent.click(screen.getByRole('option', { name: 'Fastest' }));
    expect(onChange).toHaveBeenCalledWith('conversion_time');
    expect(screen.queryByRole('listbox')).toBeNull();
  });

  it('works with the keyboard', () => {
    const onChange = vi.fn();
    render(<Select label="Sort" value="epc" options={options} onChange={onChange} />);
    const box = screen.getByRole('combobox');
    fireEvent.keyDown(box, { key: 'ArrowDown' });
    fireEvent.keyDown(box, { key: 'ArrowDown' });
    expect(box.getAttribute('aria-activedescendant')).toMatch(/-1$/);
    fireEvent.keyDown(box, { key: 'Enter' });
    expect(onChange).toHaveBeenLastCalledWith('reward_usd');
    fireEvent.keyDown(box, { key: 'f' }); // type-ahead while closed
    expect(onChange).toHaveBeenLastCalledWith('conversion_time');
    fireEvent.keyDown(box, { key: ' ' });
    fireEvent.keyDown(box, { key: 'Escape' });
    expect(screen.queryByRole('listbox')).toBeNull();
    expect(onChange).toHaveBeenCalledTimes(2);
  });
});
