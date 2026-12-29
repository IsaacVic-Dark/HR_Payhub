"use client";

import * as React from "react";
import { useAuth } from "@/lib/AuthContext";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { RecordViewOptions } from "@/components/preferences/record-view-options";

const words = (v?: string | null) => (v ? v.replace(/[_-]/g, " ") : "");

function Details({ title, rows }: { title: string; rows: [string, string | number | null | undefined][] }) {
  return (
    <Card className="mb-4 break-inside-avoid rounded-md">
      <CardHeader>
        <CardTitle className="text-base">{title}</CardTitle>
      </CardHeader>
      <CardContent className="grid grid-cols-2 gap-4 text-sm">
        {rows.map(([label, value]) => (
          <div key={label} className="min-w-0">
            <span className="text-muted-foreground">{label}</span>
            <p className="break-words font-medium">{value || "Not set"}</p>
          </div>
        ))}
      </CardContent>
    </Card>
  );
}

export default function MyProfilePage() {
  const { user } = useAuth();
  // Auth is client-only; rendering before mount would not match the server HTML.
  const [mounted, setMounted] = React.useState(false);
  React.useEffect(() => setMounted(true), []);
  if (!mounted || !user) return null;

  // The /auth/me payload carries more fields than the context type declares.
  const e = (user.employee ?? {}) as Record<string, any>;
  const name = [e.firstname, e.middlename, e.surname].filter(Boolean).join(" ") || user.email;

  return (
    <div className="p-4">
      <div className="mb-4 rounded-md border bg-white p-5">
        <h2 className="text-xl font-semibold">{name}</h2>
        <p className="text-sm capitalize text-muted-foreground">{words(user.user_type)}</p>
      </div>
      <div className="gap-4 lg:columns-2">
        <Details
          title="Contact information"
          rows={[
            ["Work email", user.email],
            ["Personal email", e.personalemail],
            ["Phone", e.phone],
          ]}
        />
        {user.employee && (
          <Details
            title="Employment details"
            rows={[
              ["Employee number", e.employee_number],
              ["Job title", e.job_title?.title],
              ["Employment type", words(e.employment_type)],
              ["Work location", words(e.work_location)],
              ["Status", words(e.status)],
            ]}
          />
        )}
        <Card className="mb-4 break-inside-avoid rounded-md">
          <CardHeader>
            <CardTitle className="text-base">Display preferences</CardTitle>
          </CardHeader>
          <CardContent>
            <RecordViewOptions />
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
