import { useState, type FormEvent } from 'react';
import type { ProfileQuestion } from '../api/types';
import { Notice } from './ui';

export type AnswerValue = string | string[];

export interface WizardAnswer {
  question_id: number;
  answer: AnswerValue;
}

function initialValue(q: ProfileQuestion): AnswerValue {
  if (q.kind === 'multiselect') return q.answer ? String(q.answer).split(',').filter(Boolean) : [];
  return q.answer != null ? String(q.answer) : '';
}

export function isAnswered(q: ProfileQuestion, v: AnswerValue | undefined): boolean {
  if (v === undefined) return false;
  if (Array.isArray(v)) return v.length > 0;
  if (q.kind === 'date') return /^\d{4}-\d{2}-\d{2}$/.test(v);
  if (q.kind === 'number') return v.trim() !== '' && !isNaN(Number(v));
  return v.trim() !== '';
}

export function buildAnswers(questions: ProfileQuestion[], values: Record<number, AnswerValue>): WizardAnswer[] {
  return questions
    .filter((q) => isAnswered(q, values[q.question_id]))
    .map((q) => {
      const v = values[q.question_id];
      return { question_id: q.question_id, answer: Array.isArray(v) ? v : v.trim() };
    });
}

interface Props {
  questions: ProfileQuestion[];
  onSubmit: (answers: WizardAnswer[]) => Promise<void>;
  submitting?: boolean;
  error?: string | null;
}

/** One question per screen with a progress bar (§10.2). */
export function ProfileWizard({ questions, onSubmit, submitting, error }: Props) {
  const [step, setStep] = useState(0);
  const [values, setValues] = useState<Record<number, AnswerValue>>(() => Object.fromEntries(questions.map((q) => [q.question_id, initialValue(q)])));
  const [localError, setLocalError] = useState<string | null>(null);

  const q = questions[step];
  const v = values[q.question_id];
  const last = step === questions.length - 1;
  const pct = Math.round(((step + 1) / questions.length) * 100);
  const inputId = `sow-q-${q.question_id}`;

  const set = (val: AnswerValue) => {
    setLocalError(null);
    setValues((prev) => ({ ...prev, [q.question_id]: val }));
  };

  const next = async (e: FormEvent) => {
    e.preventDefault();
    if (!isAnswered(q, v)) {
      setLocalError(q.kind === 'date' ? 'Please enter a valid date.' : q.kind === 'number' ? 'Please enter a number.' : 'Please answer this question to continue.');
      return;
    }
    if (!last) {
      setStep(step + 1);
      return;
    }
    await onSubmit(buildAnswers(questions, values));
  };

  const options = q.options || [];

  return (
    <form className="sow-panel sow-wizard" onSubmit={next} noValidate>
      <div className="sow-progress" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label="Profile progress">
        <div className="sow-progress__bar" style={{ width: `${pct}%` }} />
      </div>
      <p className="sow-muted sow-small">
        Question {step + 1} of {questions.length}
      </p>

      {q.kind === 'select' || q.kind === 'multiselect' ? (
        <fieldset className="sow-fieldset" key={q.question_id}>
          <legend className="sow-wizard__label">{q.label}</legend>
          {q.kind === 'multiselect' && <p className="sow-muted sow-small">Select all that apply.</p>}
          {q.kind === 'select' && options.length > 8 ? (
            <select id={inputId} aria-label={q.label} value={String(v)} onChange={(e) => set(e.target.value)}>
              <option value="">Choose…</option>
              {options.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </select>
          ) : (
            <div className={`sow-options${options.length > 6 ? ' sow-options--cols' : ''}`}>
              {options.map((o) => {
                const checked = Array.isArray(v) ? v.includes(o.value) : v === o.value;
                return (
                  <label key={o.value} className={`sow-option${checked ? ' is-checked' : ''}`}>
                    <input
                      type={q.kind === 'multiselect' ? 'checkbox' : 'radio'}
                      name={inputId}
                      value={o.value}
                      checked={checked}
                      onChange={() => {
                        if (q.kind === 'multiselect') {
                          const arr = Array.isArray(v) ? v : [];
                          set(arr.includes(o.value) ? arr.filter((x) => x !== o.value) : [...arr, o.value]);
                        } else {
                          set(o.value);
                        }
                      }}
                    />
                    <span>{o.label}</span>
                  </label>
                );
              })}
            </div>
          )}
        </fieldset>
      ) : (
        <div className="sow-field" key={q.question_id}>
          <label htmlFor={inputId} className="sow-wizard__label">
            {q.label}
          </label>
          <input
            id={inputId}
            type={q.kind === 'date' ? 'date' : q.kind === 'number' ? 'number' : 'text'}
            inputMode={q.kind === 'number' ? 'numeric' : undefined}
            value={String(v ?? '')}
            onChange={(e) => set(e.target.value)}
            max={q.kind === 'date' ? new Date().toISOString().slice(0, 10) : undefined}
            autoFocus
          />
        </div>
      )}

      {(localError || error) && <Notice tone="error">{localError || error}</Notice>}

      <div className="sow-wizard__nav">
        <button type="button" className="sow-btn sow-btn--ghost" onClick={() => setStep(step - 1)} disabled={step === 0 || submitting}>
          Back
        </button>
        <button type="submit" className="sow-btn sow-btn--primary" disabled={submitting}>
          {last ? (submitting ? 'Saving…' : 'Finish') : 'Next'}
        </button>
      </div>
    </form>
  );
}
