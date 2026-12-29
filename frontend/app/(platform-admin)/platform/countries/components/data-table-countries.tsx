"use client";

import { countryAPI } from "@/services/api/countries-counties";
import { DataTable, ColumnDef } from "@/components/table";
import { RowActions } from "@/components/row-actions";
import { Button } from "@/components/ui/button";
import { CountryType } from "@/services/api/countries-counties";
import { Eye, Pencil, Trash2, RotateCcw } from "lucide-react";
import { ExternalLink } from "lucide-react";

interface DataTableCountriesProps {
  onBulkDone?: () => void;
  fetchAll?: () => Promise<CountryType[]>;
  countries: CountryType[];
  loading: boolean;
  error: string | null;
  deleteLoading?: boolean;
  canWrite: boolean;
  pagination: {
    page: number;
    limit: number;
    totalItems: number;
    totalPages: number;
  };
  onPageChange: (page: number) => void;
  onLimitChange: (limit: number) => void;
  onView: (country: CountryType) => void;
  onViewDetails: (country: CountryType) => void;
  onEdit: (country: CountryType) => void;
  onDeactivate: (country: CountryType) => void;
  onReactivate: (country: CountryType) => void;
  emptyMessage?: string;
}

export function DataTableCountries({
  countries,
  loading,
  error,
  deleteLoading,
  canWrite,
  pagination,
  onPageChange,
  onLimitChange,
  onView,
  onViewDetails,
  onEdit,
  onDeactivate,
  onBulkDone,
  fetchAll,
  onReactivate,
  emptyMessage = "No countries found",
}: DataTableCountriesProps) {
  const getStatusBadge = (isActive: number) =>
    isActive === 1 ? (
      <span className="px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
        Active
      </span>
    ) : (
      <span className="px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800">
        Inactive
      </span>
    );

  const columns: ColumnDef<CountryType>[] = [
    {
      key: "name",
      header: "Country",
      cell: (country) => (
        <span className="font-medium text-gray-900">{country.name}</span>
      ),
    },
    {
      key: "iso2",
      header: "ISO2",
      cell: (country) => <span className="font-mono text-xs">{country.iso2}</span>,
    },
    {
      key: "iso3",
      header: "ISO3",
      cell: (country) => <span className="font-mono text-xs">{country.iso3}</span>,
    },
    {
      key: "currency",
      header: "Currency",
      cell: (country) =>
        country.currency_code ? (
          <span>
            {country.currency_code}
            {country.currency_symbol ? ` (${country.currency_symbol})` : ""}
          </span>
        ) : (
          "—"
        ),
    },
    {
      key: "phone_code",
      header: "Phone Code",
      cell: (country) => country.phone_code || "—",
    },
    {
      key: "is_active",
      header: "Status",
      cell: (country) => getStatusBadge(country.is_active),
    },
        {
      key: "actions",
      header: "Actions",
      cell: (country) => (
        <RowActions
          layout="menu"
          actions={[
            { key: "view", label: "Quick view", icon: Eye, onClick: () => onView(country) },
            { key: "details", label: "View details page", icon: ExternalLink, onClick: () => onViewDetails(country) },
            { key: "edit", label: "Edit", icon: Pencil, hidden: !canWrite, onClick: () => onEdit(country) },
            { key: "deactivate", label: "Deactivate", icon: Trash2, variant: "destructive", separatorBefore: true, hidden: !(canWrite && country.is_active === 1), disabled: deleteLoading, onClick: () => onDeactivate(country) },
            { key: "reactivate", label: "Reactivate", icon: RotateCcw, separatorBefore: true, hidden: !(canWrite && country.is_active !== 1), disabled: deleteLoading, onClick: () => onReactivate(country) },
          ]}
        />
      ),
    },
  ];

  return (
    <DataTable
      selection={{
        getId: (r) => r.id,
        resetKey: String(pagination?.totalItems),
        fetchAll: fetchAll,
        onDone: onBulkDone,
        actions: [
    { label: "Deactivate", destructive: true, when: (r) => canWrite && r.is_active === 1, run: (r) => countryAPI.deleteCountry(r.id) },
  ],
      }}
      data={countries}
      columns={columns}
            onRowClick={(country) => onView(country)}
      pagination={pagination}
      onPageChange={onPageChange}
      onLimitChange={onLimitChange}
      loading={loading}
      error={error}
      emptyMessage={emptyMessage}
    />
  );
}