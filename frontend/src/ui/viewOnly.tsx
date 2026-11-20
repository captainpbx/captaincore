import { createContext, useContext, type ReactNode } from 'react';

const ViewOnlyContext = createContext(false);

/** True while a view-only platform admin is signed in. */
export function ViewOnlyProvider({ value, children }: { value: boolean; children: ReactNode }) {
  return <ViewOnlyContext.Provider value={value}>{children}</ViewOnlyContext.Provider>;
}

export function useViewOnly(): boolean {
  return useContext(ViewOnlyContext);
}

/** Secondary buttons in a dialog footer close the dialog. They stay available. */
export const ModalFooterContext = createContext(false);
