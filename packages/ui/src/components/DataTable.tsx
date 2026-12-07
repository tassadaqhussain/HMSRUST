import * as React from 'react';
import {
  flexRender,
  getCoreRowModel,
  useReactTable,
  type ColumnDef,
  type RowSelectionState,
  type VisibilityState,
} from '@tanstack/react-table';
import {
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  Bookmark,
  ChevronLeft,
  ChevronRight,
  Columns3,
  Download,
  Search,
} from 'lucide-react';
import { cn } from '../lib/cn';
import { Button } from './Button';
import { Input } from './Inputs';
import { Checkbox } from './Controls';
import { EmptyState, ErrorState, Skeleton } from './Feedback';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from './NavigationAndToast';

export interface SavedTableView {
  name: string;
  search: string;
  sortBy?: string;
  sortDir?: 'asc' | 'desc';
  columnVisibility: VisibilityState;
}

export interface DataTableBulkAction<TData> {
  label: string;
  onClick: (rows: TData[]) => void;
  variant?: 'primary' | 'outline' | 'danger';
}

export interface DataTableProps<TData> {
  tableId: string;
  data: TData[];
  columns: ColumnDef<TData, unknown>[];
  totalCount?: number;
  page?: number;
  perPage?: number;
  onPageChange?: (page: number) => void;
  search?: string;
  onSearchChange?: (value: string) => void;
  searchPlaceholder?: string;
  sortBy?: string;
  sortDir?: 'asc' | 'desc';
  onSortChange?: (columnId: string, dir: 'asc' | 'desc') => void;
  isLoading?: boolean;
  errorMessage?: string | null;
  onRetry?: () => void;
  emptyTitle?: string;
  emptyDescription?: string;
  enableRowSelection?: boolean;
  bulkActions?: DataTableBulkAction<TData>[];
  exportFilename?: string;
  toolbarExtra?: React.ReactNode;
}

function escapeCsvCell(value: unknown): string {
  const str = value == null ? '' : String(value);
  if (/[",\n]/.test(str)) {
    return `"${str.replace(/"/g, '""')}"`;
  }
  return str;
}

export function DataTable<TData>({
  tableId,
  data,
  columns,
  totalCount,
  page = 1,
  perPage = 25,
  onPageChange,
  search = '',
  onSearchChange,
  searchPlaceholder = 'Search records...',
  sortBy,
  sortDir = 'asc',
  onSortChange,
  isLoading = false,
  errorMessage,
  onRetry,
  emptyTitle = 'No records found',
  emptyDescription = 'Adjust your search or filters, or create a new record.',
  enableRowSelection = false,
  bulkActions,
  exportFilename,
  toolbarExtra,
}: DataTableProps<TData>) {
  const [columnVisibility, setColumnVisibility] = React.useState<VisibilityState>({});
  const [rowSelection, setRowSelection] = React.useState<RowSelectionState>({});
  const [localSearch, setLocalSearch] = React.useState(search);

  const viewsStorageKey = `hms_table_views:${tableId}`;
  const [savedViews, setSavedViews] = React.useState<SavedTableView[]>(() => {
    if (typeof window === 'undefined') return [];
    try {
      const raw = window.localStorage.getItem(viewsStorageKey);
      return raw ? (JSON.parse(raw) as SavedTableView[]) : [];
    } catch {
      return [];
    }
  });

  React.useEffect(() => {
    setLocalSearch(search);
  }, [search]);

  const effectiveColumns = React.useMemo<ColumnDef<TData, unknown>[]>(() => {
    if (!enableRowSelection) return columns;
    const selectionCol: ColumnDef<TData, unknown> = {
      id: '__select__',
      header: ({ table }) => (
        <Checkbox
          aria-label="Select all rows"
          checked={table.getIsAllRowsSelected()}
          onCheckedChange={(checked) => table.toggleAllRowsSelected(Boolean(checked))}
        />
      ),
      cell: ({ row }) => (
        <Checkbox
          aria-label="Select row"
          checked={row.getIsSelected()}
          onCheckedChange={(checked) => row.toggleSelected(Boolean(checked))}
        />
      ),
      size: 40,
      enableSorting: false,
      enableHiding: false,
    };
    return [selectionCol, ...columns];
  }, [columns, enableRowSelection]);

  const table = useReactTable({
    data,
    columns: effectiveColumns,
    state: {
      columnVisibility,
      rowSelection,
    },
    onColumnVisibilityChange: setColumnVisibility,
    onRowSelectionChange: setRowSelection,
    getCoreRowModel: getCoreRowModel(),
    columnResizeMode: 'onChange',
    manualPagination: true,
    manualSorting: true,
  });

  const selectedRows = table.getSelectedRowModel().rows.map((r) => r.original);
  const total = totalCount ?? data.length;
  const lastPage = Math.max(1, Math.ceil(total / perPage));

  const saveCurrentView = () => {
    const name = `View ${savedViews.length + 1}`;
    const next = [...savedViews, { name, search: localSearch, sortBy, sortDir, columnVisibility }];
    setSavedViews(next);
    if (typeof window !== 'undefined') {
      window.localStorage.setItem(viewsStorageKey, JSON.stringify(next));
    }
  };

  const applyView = (view: SavedTableView) => {
    setColumnVisibility(view.columnVisibility);
    setLocalSearch(view.search);
    onSearchChange?.(view.search);
    if (view.sortBy && view.sortDir) {
      onSortChange?.(view.sortBy, view.sortDir);
    }
  };

  const exportCsv = () => {
    const visibleCols = table.getVisibleLeafColumns().filter((c) => c.id !== '__select__' && c.id !== 'actions');
    const headerRow = visibleCols.map((c) => escapeCsvCell(typeof c.columnDef.header === 'string' ? c.columnDef.header : c.id)).join(',');
    const bodyRows = table.getRowModel().rows.map((row) =>
      visibleCols
        .map((col) => {
          const val = row.getValue(col.id);
          return escapeCsvCell(val);
        })
        .join(',')
    );
    const csv = [headerRow, ...bodyRows].join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${exportFilename || tableId}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  };

  if (errorMessage) {
    return <ErrorState message={errorMessage} onRetry={onRetry} />;
  }

  return (
    <div className="space-y-3">
      {/* Toolbar */}
      <div className="flex flex-col gap-2 rounded-[8px] border border-[#E2E8F0] bg-white p-3 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex flex-1 flex-wrap items-center gap-2">
          {onSearchChange && (
            <div className="relative w-full sm:max-w-xs">
              <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#64748B]" aria-hidden="true" />
              <Input
                value={localSearch}
                onChange={(e) => {
                  setLocalSearch(e.target.value);
                  onSearchChange(e.target.value);
                }}
                placeholder={searchPlaceholder}
                aria-label={searchPlaceholder}
                className="pl-9"
              />
            </div>
          )}
          {toolbarExtra}
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="outline" size="sm">
                <Bookmark className="h-3.5 w-3.5" aria-hidden="true" />
                Views
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem onClick={saveCurrentView}>Save current view</DropdownMenuItem>
              {savedViews.map((v, idx) => (
                <DropdownMenuItem key={`${v.name}-${idx}`} onClick={() => applyView(v)}>
                  Apply {v.name}
                </DropdownMenuItem>
              ))}
            </DropdownMenuContent>
          </DropdownMenu>

          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="outline" size="sm">
                <Columns3 className="h-3.5 w-3.5" aria-hidden="true" />
                Columns
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              {table
                .getAllLeafColumns()
                .filter((col) => col.getCanHide())
                .map((col) => (
                  <DropdownMenuItem
                    key={col.id}
                    onSelect={(e) => {
                      e.preventDefault();
                      col.toggleVisibility(!col.getIsVisible());
                    }}
                  >
                    <Checkbox checked={col.getIsVisible()} aria-hidden="true" />
                    <span>{typeof col.columnDef.header === 'string' ? col.columnDef.header : col.id}</span>
                  </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
          </DropdownMenu>

          {exportFilename && (
            <Button variant="outline" size="sm" onClick={exportCsv}>
              <Download className="h-3.5 w-3.5" aria-hidden="true" />
              Export CSV
            </Button>
          )}
        </div>
      </div>

      {/* Bulk action bar */}
      {enableRowSelection && selectedRows.length > 0 && bulkActions && (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-[#BFDBFE] bg-[#EFF6FF] px-4 py-2 text-[13px] text-[#1D4ED8]">
          <span className="font-medium">{selectedRows.length} selected</span>
          <div className="flex flex-wrap items-center gap-2">
            {bulkActions.map((action) => (
              <Button
                key={action.label}
                size="sm"
                variant={action.variant || 'primary'}
                onClick={() => action.onClick(selectedRows)}
              >
                {action.label}
              </Button>
            ))}
          </div>
        </div>
      )}

      {/* Table */}
      {isLoading ? (
        <div className="rounded-[8px] border border-[#E2E8F0] bg-white p-4 space-y-2.5">
          <Skeleton className="h-9 w-full" />
          <Skeleton className="h-11 w-full" />
          <Skeleton className="h-11 w-full" />
          <Skeleton className="h-11 w-full" />
        </div>
      ) : data.length === 0 ? (
        <EmptyState title={emptyTitle} description={emptyDescription} />
      ) : (
        <div className="overflow-hidden rounded-[8px] border border-[#E2E8F0] bg-white">
          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left text-[13px]">
              <thead className="sticky top-0 z-10 border-b border-[#E2E8F0] bg-[#F8FAFC]">
                {table.getHeaderGroups().map((hg) => (
                  <tr key={hg.id}>
                    {hg.headers.map((header) => {
                      const canSort = header.column.getCanSort() && Boolean(onSortChange);
                      const isSorted = sortBy === header.column.id;
                      const nextDir: 'asc' | 'desc' = isSorted && sortDir === 'asc' ? 'desc' : 'asc';
                      return (
                        <th
                          key={header.id}
                          style={{ width: header.getSize() }}
                          aria-sort={isSorted ? (sortDir === 'asc' ? 'ascending' : 'descending') : undefined}
                          className="relative h-11 select-none px-4 text-[12px] font-semibold uppercase tracking-wide text-[#475569] whitespace-nowrap"
                        >
                          {header.isPlaceholder ? null : canSort ? (
                            <button
                              type="button"
                              onClick={() => onSortChange?.(header.column.id, nextDir)}
                              className="inline-flex items-center gap-1.5 hover:text-[#0F172A] cursor-pointer"
                            >
                              {flexRender(header.column.columnDef.header, header.getContext())}
                              {isSorted ? (
                                sortDir === 'asc' ? (
                                  <ArrowUp className="h-3.5 w-3.5" aria-hidden="true" />
                                ) : (
                                  <ArrowDown className="h-3.5 w-3.5" aria-hidden="true" />
                                )
                              ) : (
                                <ArrowUpDown className="h-3.5 w-3.5 opacity-40" aria-hidden="true" />
                              )}
                            </button>
                          ) : (
                            flexRender(header.column.columnDef.header, header.getContext())
                          )}
                          {header.column.getCanResize() && (
                            <div
                              onMouseDown={header.getResizeHandler()}
                              onTouchStart={header.getResizeHandler()}
                              className="absolute right-0 top-2 bottom-2 w-1 cursor-col-resize hover:bg-[#2563EB]/40"
                            />
                          )}
                        </th>
                      );
                    })}
                  </tr>
                ))}
              </thead>
              <tbody className="divide-y divide-[#E2E8F0]">
                {table.getRowModel().rows.map((row) => (
                  <tr
                    key={row.id}
                    className={cn(
                      'min-h-[46px] transition-colors hover:bg-[#F8FAFC]',
                      row.getIsSelected() && 'bg-[#EFF6FF]/60'
                    )}
                  >
                    {row.getVisibleCells().map((cell) => (
                      <td key={cell.id} className="px-4 py-3 text-[#0F172A] align-middle">
                        {flexRender(cell.column.columnDef.cell, cell.getContext())}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {/* Pagination */}
          {onPageChange && (
            <div className="flex flex-col gap-2 border-t border-[#E2E8F0] bg-[#F8FAFC] px-4 py-2.5 text-[13px] text-[#475569] sm:flex-row sm:items-center sm:justify-between">
              <div className="tabular-nums">
                Page <span className="font-medium text-[#0F172A]">{page}</span> of{' '}
                <span className="font-medium text-[#0F172A]">{lastPage}</span> ({total} total records)
              </div>
              <div className="flex items-center gap-2">
                <Button
                  variant="outline"
                  size="sm"
                  disabled={page <= 1}
                  onClick={() => onPageChange(page - 1)}
                >
                  <ChevronLeft className="h-4 w-4" />
                  Previous
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  disabled={page >= lastPage}
                  onClick={() => onPageChange(page + 1)}
                >
                  Next
                  <ChevronRight className="h-4 w-4" />
                </Button>
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
