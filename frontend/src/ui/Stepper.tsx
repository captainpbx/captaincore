type Step = { id: string; title: string };

export function Stepper({ steps, current }: { steps: readonly Step[]; current: number }) {
  return (
    <ol className="ax-stepper" aria-hidden="true">
      {steps.map((item, i) => (
        <li key={item.id} className={i === current ? 'is-current' : i < current ? 'is-done' : undefined}>
          {item.title}
        </li>
      ))}
    </ol>
  );
}
