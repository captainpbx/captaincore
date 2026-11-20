import type { ReactNode, TableHTMLAttributes } from 'react';

export type TableColumn = {
  key: string;
  header: ReactNode;
  className?: string;
};

export type TableRow = {
  key: string;
  [column: string]: ReactNode;
};

type Props = TableHTMLAttributes<HTMLTableElement> & {
  children?: ReactNode;
  empty?: ReactNode;
  wrapClassName?: string;
  columns?: TableColumn[];
  rows?: TableRow[];
};

export function Table({ children, empty, wrapClassName, className, columns, rows, ...rest }: Props) {
  const extra = className ? ` ${className}` : '';
  const wrap = wrapClassName ? ` ${wrapClassName}` : '';
  const fromRows =
    columns && rows
      ? (
          <>
            <thead>
              <tr>
                {columns.map((col) => (
                  <th key={col.key} className={col.className}>
                    {col.header}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.key}>
                  {columns.map((col) => (
                    <td key={col.key} className={col.className}>
                      {row[col.key]}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </>
        )
      : children;

  return (
    <div className={`ax-table-wrap${wrap}`}>
      <table className={`ax-table${extra}`} {...rest}>
        {fromRows}
      </table>
      {empty ? <div className="ax-table-empty">{empty}</div> : null}
    </div>
  );
}

export function CellTitle({ children }: { children: ReactNode }) {
  return <div className="ax-cell-title">{children}</div>;
}

export function CellSub({ children }: { children: ReactNode }) {
  return <div className="ax-cell-sub">{children}</div>;
}
