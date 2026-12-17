/**
 * CaptainPBX UI kit (Captain Core). Modules import from `@captaincore/ui`.
 * Do not copy these components into module trees. Re-brand via `--captain-*` tokens.
 */
export { Page, usePageLoading } from './Page';
export { Metric } from './Metric';
export { Chart, Heatmap, Legend, Split, Ranking, ReportCard, ReportFrame, type ChartSeries, type ChartTone, type Share } from './charts';
export { RangeBar } from './RangeBar';
export { FilterBar, FilterInput, FilterSelect, SearchBox, type FilterChip } from './FilterBar';
export { DataTable, type DataColumn, type SortState } from './DataTable';
export { Drawer } from './Drawer';
export { FormSection, RecordForm } from './FormSection';
export { SecretInput } from './SecretInput';
export { SaveBar } from './SaveBar';
export { AppHeader, AppLayout, NavToggle, SideNav, useNavMenu, overlayHost, OVERLAY_HOST_ID, type SideNavGroup, type SideNavItem } from './shell';
export { Button, type ButtonVariant } from './Button';
export { ViewOnlyProvider, useViewOnly } from './viewOnly';
export { Table, CellTitle, CellSub, type TableColumn, type TableRow } from './Table';
export { RowExpandButton } from './RowExpandButton';
export { Field, Fields } from './Field';
export { HelpTip } from './HelpTip';
export { ColHelp } from './ColHelp';
export { FormBar } from './FormBar';
export { Modal } from './Modal';
export { Confirm } from './Confirm';
export { ToastProvider, useToast, type ToastKind } from './Toast';
export { Pagination } from './Pagination';
export { Alert, Badge } from './Alert';
export { Toolbar } from './Toolbar';
export { Panel, PanelGrid } from './Panel';
export { Stepper } from './Stepper';
export { Tabs, TabPanel, type TabItem } from './Tabs';
export { AudioPlayer } from './AudioPlayer';
export { TranscriptPanel } from './TranscriptPanel';
export { BrowserMicRecorder } from './BrowserMicRecorder';
export { MediaAuthorStudio, type MediaAuthorSaveResult, type MediaAuthorSource, type MediaAuthorTrack } from './MediaAuthorStudio';
export { ToolRow } from './ToolRow';
export {
  DestinationPicker,
  type DestinationValue,
  type DestinationCategory,
  type DestinationTarget,
} from './DestinationPicker';
export { Spinner, EmptyState } from './EmptyState';
export { BootSplash } from './BootSplash';
export { ApiDocsLink } from './ApiDocsLink';
export { RichTextEditor, toEditorHtml, htmlToPlain, type RichTextEditorHandle } from './RichTextEditor';
export { Toggle } from './Toggle';
export { AudioSlot, seedPromptLibrary, type PromptOption } from './AudioSlot';
export { PromptPicker } from './PromptPicker';
export { askFirst } from './ask';
