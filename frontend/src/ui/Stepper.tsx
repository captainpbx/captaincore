type Step = { id: string; title: string };

/** With onSelect every step is a button, so people can go straight to what they want to change. */
export function Stepper({ steps, current, onSelect }: { steps: readonly Step[]; current: number; onSelect?: (index: number) => void }) {
  return (
    <ol className="ax-stepper" aria-hidden={onSelect ? undefined : true}>
      {steps.map((item, i) => (
        <li key={item.id} className={i === current ? 'is-current' : i < current ? 'is-done' : undefined}>
          {onSelect ? (
            <button type="button" aria-current={i === current ? 'step' : undefined} onClick={() => onSelect(i)}>
              {item.title}
            </button>
          ) : (
            item.title
          )}
        </li>
      ))}
    </ol>
  );
}
