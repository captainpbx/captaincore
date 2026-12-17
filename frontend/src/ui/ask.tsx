import { useEffect, useState } from 'react';
import { useT } from '../i18n';
import { Confirm } from './Confirm';

type Question = { message: string; label?: string; danger: boolean; answer: (yes: boolean) => void };

let show: ((question: Question) => void) | null = null;

/** Ask before something that cannot be undone. Resolves to true when the person agrees. */
export function askFirst(message: string, options: { label?: string; danger?: boolean } = {}): Promise<boolean> {
  if (show === null) {
    return Promise.resolve(window.confirm(message));
  }
  const ask = show;
  return new Promise((answer) => ask({ message, label: options.label, danger: options.danger ?? true, answer }));
}

/** Shows the question. Mounted once, with the toasts. */
export function AskHost() {
  const t = useT('captaincore');
  const [question, setQuestion] = useState<Question | null>(null);
  useEffect(() => {
    show = setQuestion;
    return () => {
      show = null;
    };
  }, []);
  if (question === null) {
    return null;
  }
  const close = (yes: boolean): void => {
    setQuestion(null);
    question.answer(yes);
  };
  const long = question.message.length > 70;
  return (
    <Confirm
      title={long ? t('confirm.title') : question.message}
      body={long ? question.message : undefined}
      confirmLabel={question.label ?? (question.danger ? t('action.delete') : undefined)}
      danger={question.danger}
      onCancel={() => close(false)}
      onConfirm={() => close(true)}
    />
  );
}
