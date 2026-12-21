import { useEffect, useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../api/client';
import type { ProfileAnswersResponse, ProfileQuestion } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { ProfileWizard, type WizardAnswer } from '../components/ProfileWizard';
import { ErrorBox, Notice, Spinner } from '../components/ui';
import { useAsync } from '../lib/useAsync';

export function ProfileQuestionsPage() {
  const { refreshMe } = useAuth();
  const navigate = useNavigate();
  const { data, error, loading, reload } = useAsync(() => api<ProfileQuestion[]>('/me/profile-questions'), []);
  const [submitting, setSubmitting] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);
  const [result, setResult] = useState<ProfileAnswersResponse | null>(null);

  useEffect(() => {
    document.title = 'Your profile';
  }, []);

  const submit = async (answers: WizardAnswer[]) => {
    setSubmitting(true);
    setSubmitError(null);
    try {
      const res = await api<ProfileAnswersResponse>('/me/profile-answers', { method: 'POST', body: { answers } });
      await refreshMe();
      if (res && res.missing_profiler_qualifications > 0) {
        setResult(res);
      } else {
        navigate('/', { replace: true });
      }
    } catch (e) {
      setSubmitError(errorMessage(e));
    } finally {
      setSubmitting(false);
    }
  };

  if (loading) {
    return (
      <div className="sow-center">
        <Spinner />
      </div>
    );
  }
  if (error) {
    return (
      <div className="sow-page sow-narrow">
        <ErrorBox message={error} onRetry={reload} />
      </div>
    );
  }
  if (!data || data.length === 0) return <Navigate to="/" replace />;

  return (
    <div className="sow-page sow-narrow">
      <h1 className="sow-page__title">Tell us about yourself</h1>
      <p className="sow-muted">Your answers help us match you with surveys you qualify for. They are never shown to other users.</p>
      {result ? (
        <div className="sow-panel">
          <Notice tone="info">
            Thanks! Your profile is saved. {result.missing_profiler_qualifications} more profile detail
            {result.missing_profiler_qualifications === 1 ? ' is' : 's are'} still missing for some survey partners — you may see fewer surveys until they are
            completed.
          </Notice>
          <button type="button" className="sow-btn sow-btn--primary" onClick={() => navigate('/', { replace: true })}>
            Continue to surveys
          </button>
        </div>
      ) : (
        <ProfileWizard questions={data} onSubmit={submit} submitting={submitting} error={submitError} />
      )}
    </div>
  );
}
