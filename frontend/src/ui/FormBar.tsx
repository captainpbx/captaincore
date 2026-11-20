import type { FormHTMLAttributes, ReactNode } from 'react';

type Props = FormHTMLAttributes<HTMLFormElement> & {
  children: ReactNode;
};

export function FormBar({ children, className, ...rest }: Props) {
  const extra = className ? ` ${className}` : '';
  return (
    <form className={`ax-formbar${extra}`} {...rest}>
      {children}
    </form>
  );
}
