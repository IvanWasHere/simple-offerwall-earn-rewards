import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ProfileQuestion } from '../api/types';
import { ProfileWizard, buildAnswers } from './ProfileWizard';

afterEach(cleanup);

const questions: ProfileQuestion[] = [
  { question_id: 5, kind: 'date', label: 'Date of birth', answer: null },
  {
    question_id: 7,
    kind: 'select',
    label: 'Gender',
    options: [
      { value: '1', label: 'Male' },
      { value: '2', label: 'Female' },
    ],
    answer: null,
  },
  {
    question_id: 9,
    kind: 'multiselect',
    label: 'Hobbies',
    options: [
      { value: 'a', label: 'Art' },
      { value: 'b', label: 'Books' },
      { value: 'c', label: 'Cars' },
    ],
    answer: 'c',
  },
];

describe('ProfileWizard', () => {
  it('walks through one question per screen and submits all answers', async () => {
    const onSubmit = vi.fn().mockResolvedValue(undefined);
    render(<ProfileWizard questions={questions} onSubmit={onSubmit} />);

    expect(screen.getByText('Question 1 of 3')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    expect(screen.getByRole('alert').textContent).toMatch(/valid date/);

    fireEvent.change(screen.getByLabelText('Date of birth'), { target: { value: '1995-05-31' } });
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));

    expect(screen.getByText('Question 2 of 3')).toBeTruthy();
    fireEvent.click(screen.getByLabelText('Female'));
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));

    expect(screen.getByText('Question 3 of 3')).toBeTruthy();
    // pre-filled "c" stays, add "a"
    expect((screen.getByLabelText('Cars') as HTMLInputElement).checked).toBe(true);
    fireEvent.click(screen.getByLabelText('Art'));

    // back keeps the answer
    fireEvent.click(screen.getByRole('button', { name: 'Back' }));
    expect((screen.getByLabelText('Female') as HTMLInputElement).checked).toBe(true);
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));

    fireEvent.click(screen.getByRole('button', { name: 'Finish' }));
    await Promise.resolve();
    expect(onSubmit).toHaveBeenCalledWith([
      { question_id: 5, answer: '1995-05-31' },
      { question_id: 7, answer: '2' },
      { question_id: 9, answer: ['c', 'a'] },
    ]);
  });

  it('buildAnswers skips unanswered questions', () => {
    expect(buildAnswers(questions, { 5: '', 7: '1', 9: [] })).toEqual([{ question_id: 7, answer: '1' }]);
  });
});
