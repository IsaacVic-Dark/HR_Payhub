"use client";

import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { BulkBar, Selection, useSelection } from "@/components/bulk-actions";
import { Checkbox } from "@/components/ui/checkbox";
import React, { ReactNode } from "react";
import { ChevronLeft, ChevronRight, Search } from "lucide-react";

export interface ColumnDef<T> {
  key: string;
  header: string;
  cell: (row: T) => ReactNode;
  className?: string;
}

export interface PaginationState {
  page: number;
  limit: number;
  totalItems: number;
  totalPages: number;
}

interface DataTableProps<T> {
  data: T[];
  columns: ColumnDef<T>[];
  pagination?: PaginationState;
  onPageChange?: (page: number) => void;
  onLimitChange?: (limit: number) => void;
  loading?: boolean;
  error?: string | null;
  emptyMessage?: string;
  className?: string;
  tableTitle?: ReactNode;
  button?: ReactNode;
  searchInput?: React.InputHTMLAttributes<HTMLInputElement> & {
    inputClassName?: string;
  };
  filters?: ReactNode;
  /**
   * Makes the whole row clickable (e.g. open the view drawer). Clicks on
   * buttons, links, inputs, checkboxes or anything marked data-no-row-click
   * are ignored, so the Actions cell keeps working.
   */
  onRowClick?: (row: T) => void;
  /** Adds a checkbox column and a bulk action bar. */
  selection?: Selection<NoInfer<T>>;
}

const INTERACTIVE_SELECTOR =
  "button, a, input, select, textarea, label, [role='checkbox'], [role='menuitem'], [data-no-row-click]";

export function DataTable<T>({
  data,
  columns,
  pagination,
  onPageChange,
  onLimitChange,
  loading = false,
  error = null,
  emptyMessage = "No data found",
  className = "",
  tableTitle,
  button,
  searchInput,
  filters,
  onRowClick,
  selection,
}: DataTableProps<T>) {
  const selected = useSelection(data, selection);

  if (loading) {
    return (
      <div className="w-full mx-auto p-4 bg-white">
        <div className="rounded-lg shadow-sm border p-4 flex items-center justify-center py-12">
          <p className="text-gray-500">Loading...</p>
        </div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="w-full mx-auto p-4 bg-white">
        <div className="rounded-lg shadow-sm border p-4 flex items-center justify-center py-12">
          <div className="text-center">
            <p className="text-red-600 font-medium">Error loading data</p>
            <p className="text-gray-500 text-sm mt-1">{error}</p>
          </div>
        </div>
      </div>
    );
  }

  const handlePageChange = (newPage: number) => {
    if (
      onPageChange &&
      pagination &&
      newPage > 0 &&
      newPage <= pagination.totalPages
    ) {
      onPageChange(newPage);
    }
  };

  const handleLimitChange = (newLimit: number) => {
    if (onLimitChange) {
      onLimitChange(newLimit);
    }
  };

  return (
    <div className={`w-full mx-auto p-4 bg-white ${className}`}>
      {/* Header Bar */}
      {(tableTitle || filters || searchInput || button) && (
        <div className="flex items-center justify-between mb-4">
          {/* Left: Title */}
          <div>
            {tableTitle &&
              (typeof tableTitle === "string" ? (
                <h2 className="text-base font-semibold text-gray-900">
                  {tableTitle}
                </h2>
              ) : (
                tableTitle
              ))}
          </div>

          {/* Right: Filters + Search + Button */}
          <div className="flex items-center gap-2">
            {filters && filters}

            {searchInput &&
              (() => {
                const { inputClassName, ...inputProps } = searchInput;
                return (
                  <div className="relative">
                    <Search className="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400 pointer-events-none" />
                    <input
                      {...inputProps}
                      className={`pl-8 pr-3 py-1.5 border border-gray-300 rounded-md text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent bg-white ${inputClassName || ""}`}
                    />
                  </div>
                );
              })()}

            {button && button}
          </div>
        </div>
      )}
      {selection && (
        <BulkBar selection={selection} state={selected} total={pagination?.totalItems ?? data.length} />
      )}
      <div className="">
        {/* Table */}
        <div className="bg-white overflow-x-auto">
          {data.length === 0 ? (
            <div className="flex items-center justify-center py-12">
              <div className="text-center">
                <p className="text-gray-500 font-medium">{emptyMessage}</p>
              </div>
            </div>
          ) : (
            <table className="w-full min-w-max">
              <thead className="border-b border-gray-200">
                <tr>
                  {selection && (
                    <th className="w-10 px-4 py-3">
                      <Checkbox
                        checked={selected.pageState}
                        onCheckedChange={(v) => selected.togglePage(v === true)}
                        aria-label="Select all on this page"
                      />
                    </th>
                  )}
                  {columns.map((column) => (
                    <th
                      key={column.key}
                      className={`px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider ${column.className || ""}`}
                    >
                      {column.header}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="bg-white divide-y divide-gray-200">
                {data.map((row, index) => (
                  <tr
                    key={selection ? selection.getId(row) : index}
                    className={`hover:bg-gray-50 ${onRowClick ? "cursor-pointer" : ""}`}
                    onClick={
                      onRowClick
                        ? (e) => {
                            const target = e.target as HTMLElement;
                            if (target.closest(INTERACTIVE_SELECTOR)) return;
                            onRowClick(row);
                          }
                        : undefined
                    }
                    onKeyDown={
                      onRowClick
                        ? (e) => {
                            if (e.target !== e.currentTarget) return;
                            if (e.key === "Enter" || e.key === " ") {
                              e.preventDefault();
                              onRowClick(row);
                            }
                          }
                        : undefined
                    }
                    tabIndex={onRowClick ? 0 : undefined}
                  >
                    {selection && (
                      <td className="w-10 px-4 py-4" data-no-row-click>
                        <Checkbox
                          checked={selected.has(row)}
                          onCheckedChange={(v) => selected.toggle(row, v === true)}
                          aria-label="Select row"
                        />
                      </td>
                    )}
                    {columns.map((column) => (
                      <td
                        key={`${index}-${column.key}`}
                        className={`px-4 py-4 text-xs text-gray-900 ${column.className || ""}`}
                      >
                        {column.cell(row)}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>

        {/* Pagination */}
        {pagination && data.length > 0 && (
          <div className="flex items-center justify-between mt-6 px-4 py-4 bg-gray-50 rounded-lg">
            <div className="flex items-center gap-4">
              <span className="text-xs text-gray-700">
                Showing {(pagination.page - 1) * pagination.limit + 1} to{" "}
                {Math.min(
                  pagination.page * pagination.limit,
                  pagination.totalItems,
                )}{" "}
                of {pagination.totalItems} results
              </span>
              {onLimitChange && (
                <div className="flex items-center gap-2">
                  <span className="text-xs text-gray-700">Rows per page:</span>
                  <Select value={String(pagination.limit)} onValueChange={(v) => handleLimitChange(Number(v))}>
                    <SelectTrigger size="sm" className="w-20 text-xs" aria-label="Rows per page">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent side="top">
                      {[5, 10, 20, 25, 50, 100].map((n) => (
                        <SelectItem key={n} value={String(n)}>{n}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
              )}
            </div>

            {onPageChange && (
              <div className="flex items-center gap-1">
                <button
                  onClick={() => handlePageChange(pagination.page - 1)}
                  disabled={pagination.page === 1}
                  className={`flex items-center gap-1 px-2 py-1 text-xs rounded-md transition-colors ${
                    pagination.page === 1
                      ? "text-gray-400 cursor-not-allowed"
                      : "text-gray-700 hover:bg-gray-200"
                  }`}
                >
                  <ChevronLeft className="w-3 h-3" />
                  Previous
                </button>

                {Array.from(
                  { length: Math.min(pagination.totalPages, 5) },
                  (_, i) => {
                    let pageNumber;

                    if (pagination.totalPages <= 5) {
                      pageNumber = i + 1;
                    } else if (pagination.page <= 3) {
                      pageNumber = i + 1;
                    } else if (pagination.page >= pagination.totalPages - 2) {
                      pageNumber = pagination.totalPages - 4 + i;
                    } else {
                      pageNumber = pagination.page - 2 + i;
                    }

                    return (
                      <button
                        key={pageNumber}
                        onClick={() => handlePageChange(pageNumber)}
                        className={`px-2 py-1 text-xs rounded-md transition-colors ${
                          pagination.page === pageNumber
                            ? "bg-blue-600 text-white"
                            : "text-gray-700 hover:bg-gray-200"
                        }`}
                      >
                        {pageNumber}
                      </button>
                    );
                  },
                )}

                <button
                  onClick={() => handlePageChange(pagination.page + 1)}
                  disabled={pagination.page === pagination.totalPages}
                  className={`flex items-center gap-1 px-2 py-1 text-xs rounded-md transition-colors ${
                    pagination.page === pagination.totalPages
                      ? "text-gray-400 cursor-not-allowed"
                      : "text-gray-700 hover:bg-gray-200"
                  }`}
                >
                  Next
                  <ChevronRight className="w-3 h-3" />
                </button>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
}
