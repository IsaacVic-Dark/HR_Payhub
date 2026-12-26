"use client";
import React, { useEffect, useRef, useState } from "react";

const PURPLE = "#895bf5";
const PURPLE_DARK = "#7c4ee0";
const PURPLE_LIGHT = "#f4f0fe";

type NavGroup = {
  title: string;
  items: { id: string; label: string }[];
};

const NAV: NavGroup[] = [
  {
    title: "Getting started",
    items: [
      { id: "introduction", label: "Introduction" },
      { id: "setup", label: "Settings & loan types" },
      { id: "lifecycle", label: "Loan lifecycle" },
    ],
  },
  {
    title: "Employer loans",
    items: [
      { id: "applying", label: "Applying for a loan" },
      { id: "validation", label: "Validation rules" },
      { id: "limits", label: "Deduction limits" },
      { id: "approvals", label: "Approval workflow" },
      { id: "disbursement", label: "Disbursement" },
      { id: "appeals", label: "Appeals" },
      { id: "editing", label: "Editing & deleting" },
    ],
  },
  {
    title: "Check-off loans",
    items: [
      { id: "checkoff", label: "Adding a check-off loan" },
      { id: "checkoff-manage", label: "Approving & managing" },
    ],
  },
  {
    title: "Repayment",
    items: [
      { id: "payroll", label: "Payroll deductions" },
      { id: "manual", label: "Manual repayments" },
      { id: "progress", label: "Tracking progress" },
    ],
  },
  {
    title: "Access",
    items: [
      { id: "permissions", label: "Who can do what" },
      { id: "notifications", label: "Notifications" },
    ],
  },
  {
    title: "Reference",
    items: [
      { id: "finding", label: "Finding loans" },
      { id: "api", label: "API endpoints" },
      { id: "troubleshooting", label: "Troubleshooting" },
      { id: "faq", label: "FAQ" },
    ],
  },
];

const FLAT_IDS = NAV.flatMap((g) => g.items.map((i) => i.id));

function Callout({
  kind,
  title,
  children,
}: {
  kind: "note" | "warning";
  title: string;
  children: React.ReactNode;
}) {
  const styles =
    kind === "note"
      ? { border: "border-l-4", borderColor: PURPLE, bg: PURPLE_LIGHT, dot: PURPLE }
      : { border: "border-l-4", borderColor: "#d97706", bg: "#fffaf0", dot: "#d97706" };
  return (
    <div
      className={`${styles.border} rounded-r-md p-4 my-6 text-sm leading-relaxed`}
      style={{ borderColor: styles.borderColor, backgroundColor: styles.bg }}
    >
      <p className="font-semibold mb-1 flex items-center gap-2" style={{ color: styles.dot }}>
        <span className="w-1.5 h-1.5 rounded-full" style={{ backgroundColor: styles.dot }} />
        {title}
      </p>
      <div className="text-gray-700">{children}</div>
    </div>
  );
}

function CodeBlock({ children }: { children: string }) {
  return (
    <pre className="bg-gray-900 text-gray-100 rounded-md p-4 text-xs leading-relaxed overflow-x-auto my-6 font-mono">
      <code>{children}</code>
    </pre>
  );
}

function InlineCode({ children }: { children: React.ReactNode }) {
  return (
    <code className="font-mono text-[13px] px-1.5 py-0.5 rounded bg-gray-100 text-gray-800 border border-gray-200">
      {children}
    </code>
  );
}

function Section({
  id,
  title,
  eyebrow,
  children,
}: {
  id: string;
  title: string;
  eyebrow?: string;
  children: React.ReactNode;
}) {
  return (
    <section id={id} className="scroll-mt-24 mb-16">
      {eyebrow && (
        <p className="text-xs font-bold uppercase tracking-widest mb-2" style={{ color: PURPLE }}>
          {eyebrow}
        </p>
      )}
      <h2 className="text-2xl font-bold text-gray-900 mb-4">{title}</h2>
      <div className="text-[15px] leading-7 text-gray-600 space-y-4">{children}</div>
    </section>
  );
}

function Table({ head, rows }: { head: string[]; rows: string[][] }) {
  return (
    <div className="overflow-x-auto my-6">
      <table className="w-full text-sm border border-gray-200 rounded-md overflow-hidden">
        <thead>
          <tr className="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
            {head.map((h) => (
              <th key={h} className="px-4 py-2 font-semibold">{h}</th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-gray-100 align-top">
          {rows.map((row) => (
            <tr key={row.join("|")}>
              {row.map((cell, i) => (
                <td key={i} className={i === 0 ? "px-4 py-2 font-medium text-gray-800" : "px-4 py-2 text-gray-500"}>{cell}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Bullets({ items }: { items: string[] }) {
  return (
    <ul className="list-disc pl-5 space-y-1.5">
      {items.map((item) => (
        <li key={item}>{item}</li>
      ))}
    </ul>
  );
}

function Answers({ items }: { items: [string, string][] }) {
  return (
    <div className="space-y-4">
      {items.map(([q, a]) => (
        <div key={q}>
          <p className="font-semibold text-gray-900 text-sm mb-1">{q}</p>
          <p>{a}</p>
        </div>
      ))}
    </div>
  );
}

export default function LoanDocsPage() {
  const [activeId, setActiveId] = useState<string>(FLAT_IDS[0]);
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const observerRef = useRef<IntersectionObserver | null>(null);

  useEffect(() => {
    const headings = FLAT_IDS.map((id) => document.getElementById(id)).filter(
      (el): el is HTMLElement => !!el
    );

    observerRef.current = new IntersectionObserver(
      (entries) => {
        const visible = entries
          .filter((e) => e.isIntersecting)
          .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
        if (visible[0]) setActiveId(visible[0].target.id);
      },
      { rootMargin: "-96px 0px -70% 0px", threshold: 0 }
    );

    headings.forEach((h) => observerRef.current?.observe(h));
    return () => observerRef.current?.disconnect();
  }, []);

  const navigateHome = () => {
    window.location.href = "/landing";
  };

  return (
    <div className="min-h-screen bg-white text-gray-900">
      {/* ─── HEADER ─── */}
      <header className="sticky top-0 z-50 bg-white/90 backdrop-blur border-b border-gray-100">
        <div className="max-w-7xl mx-auto px-6 h-14 flex items-center justify-between gap-6">
          <div className="flex items-center gap-4 min-w-0">
            <button
              onClick={navigateHome}
              className="flex items-center gap-1.5 shrink-0"
              aria-label="Back to PayKe home"
            >
              <span className="text-xl font-bold" style={{ color: PURPLE }}>
                Pay<span className="text-gray-900">Ke</span>
              </span>
            </button>
            <span className="text-gray-300 hidden sm:inline">/</span>
            <span className="text-sm font-medium text-gray-500 hidden sm:inline">Docs</span>
          </div>

          <div className="flex-1 max-w-sm hidden md:block">
            <div className="flex items-center gap-2 text-sm text-gray-400 border border-gray-200 rounded-md px-3 py-1.5">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <circle cx="11" cy="11" r="7" />
                <line x1="21" y1="21" x2="16.65" y2="16.65" />
              </svg>
              Search docs…
              <span className="ml-auto text-xs border border-gray-200 rounded px-1.5 py-0.5 font-mono">⌘K</span>
            </div>
          </div>

          <div className="flex items-center gap-3 shrink-0">
            <button
              onClick={() => setSidebarOpen((s) => !s)}
              className="md:hidden text-sm font-medium text-gray-700 border border-gray-300 rounded-md px-3 py-1.5"
            >
              Menu
            </button>
            <button
              onClick={navigateHome}
              className="hidden md:inline text-sm text-gray-600 hover:text-gray-900 font-medium transition-colors"
            >
              Back to site
            </button>
            <button
              onClick={navigateHome}
              className="text-sm font-semibold text-white px-4 py-2 rounded-md transition-all hover:opacity-90"
              style={{ backgroundColor: PURPLE }}
            >
              Request a Demo
            </button>
          </div>
        </div>
      </header>

      <div className="max-w-7xl mx-auto px-6 flex gap-10">
        {/* ─── LEFT SIDEBAR ─── */}
        <aside
          className={`${
            sidebarOpen ? "block" : "hidden"
          } md:block w-full md:w-56 shrink-0 border-r border-gray-100 md:sticky md:top-14 md:h-[calc(100vh-56px)] md:overflow-y-auto py-8 pr-4`}
        >
          <p className="text-xs font-bold uppercase tracking-widest text-gray-400 mb-4">
            Loans
          </p>
          <nav className="space-y-6">
            {NAV.map((group) => (
              <div key={group.title}>
                <p className="text-xs font-semibold text-gray-900 mb-2">{group.title}</p>
                <ul className="space-y-1.5 border-l border-gray-100">
                  {group.items.map((item) => {
                    const active = activeId === item.id;
                    return (
                      <li key={item.id}>
                        <a
                          href={`#${item.id}`}
                          onClick={() => setSidebarOpen(false)}
                          className="block pl-3 -ml-px text-[13px] py-1 transition-colors"
                          style={{
                            borderLeft: active ? `2px solid ${PURPLE}` : "2px solid transparent",
                            color: active ? PURPLE : "#6b7280",
                            fontWeight: active ? 600 : 500,
                            marginLeft: "-1px",
                          }}
                        >
                          {item.label}
                        </a>
                      </li>
                    );
                  })}
                </ul>
              </div>
            ))}
          </nav>
        </aside>

        {/* ─── MAIN CONTENT ─── */}
        <main className="min-w-0 flex-1 py-10 max-w-3xl">
          <p className="text-xs font-bold uppercase tracking-widest mb-2" style={{ color: PURPLE }}>
            Documentation
          </p>
          <h1 className="text-3xl md:text-4xl font-extrabold text-gray-900 mb-3">
            How PayKe handles loans
          </h1>
          <p className="text-gray-500 text-[15px] leading-7 mb-10">
            Everything about employer loans and check-off loans: applying, validation,
            approvals, payroll recovery, limits and access.
          </p>

          <Section id="introduction" title="Introduction">
            <p>PayKe handles two kinds of loan. An <strong>employer loan</strong> is money your organisation lends, approved in stages and repaid with reducing-balance interest. A <strong>check-off loan</strong> is a bank or SACCO loan that payroll deducts and remits on the lender&apos;s behalf.</p>
            <p>Staff manage loans from the <InlineCode>Loans</InlineCode> page. Employees apply and follow their own from <InlineCode>My Loans</InlineCode>.</p>
            <Table head={["", "Employer loan", "Check-off loan"]} rows={[["Lender", "Your organisation", "Bank or SACCO"], ["Approval", "Manager, HR, Finance if large, disbursement", "Admin only"], ["Interest", "Reducing balance, from the loan type", "Set by the lender, already inside the instalment"], ["Supporting file", "None", "Signed check-off form"], ["Affected by the loans on/off switch", "Yes", "No"]]} />
          </Section>

          <Section id="setup" title="Settings & loan types">
            <p>The organisation admin controls two settings in company settings:</p>
            <Bullets items={["Loans enabled: when off, no employer loan can be applied for, created or appealed. Loans already running keep being deducted, and check-off stays available.", "Deduction threshold: from 1% to 50% of remaining pay. The default and legal maximum is 50%."]} />
            <p>Each employer loan type is configured with:</p>
            <Table head={["Setting", "Effect"]} rows={[["Name", "Shown on applications and the payslip"], ["Interest rate", "Annual rate, charged monthly on the balance"], ["Maximum amount", "Requests above it are rejected. Blank means no maximum"], ["Finance threshold", "Amounts above it also need Finance approval"], ["Minimum employment months", "Service needed to qualify. Defaults to 6"], ["Active and approved", "Only these types can be chosen"]]} />
            <Callout kind="warning" title="Keep the Check-off Loan type">A hidden-purpose type named Check-off Loan is created automatically and may appear in company settings. Do not delete it: deleting it would also delete every check-off loan.</Callout>
            <p>A loan keeps the threshold that applied when it was made, even if the setting changes later.</p>
          </Section>

          <Section id="lifecycle" title="Loan lifecycle" eyebrow="Overview">
            <CodeBlock>{`Employer:   validated → manager_approved → hr_approved* → finance_approved → approved → repaid
Check-off:  pending → approved → repaid | stopped
                    ↘ rejected

* hr_approved only when the amount is above the finance threshold`}</CodeBlock>
            <Table head={["Status", "Meaning"]} rows={[["Pending", "Check-off awaiting admin approval"], ["Validated", "Passed system checks, awaiting line manager"], ["System rejected", "Failed an automatic check"], ["Manager approved / rejected", "Line manager decided. Approved waits for HR"], ["HR approved / rejected", "HR approved waits for Finance"], ["Compliance review", "Put on hold by HR"], ["Finance approved / rejected", "Approved is ready for disbursement"], ["Approved (Active)", "Running and deducted by payroll"], ["Appealed", "Employee has challenged a rejection"], ["Rejected", "Final rejection"], ["Stopped", "Check-off deductions ended early"], ["Repaid", "Balance is zero"]]} />
          </Section>

          <Section id="applying" title="Applying for a loan" eyebrow="Employer loans">
            <p>Employees use <InlineCode>My Loans</InlineCode> and choose Apply. Admins, HR managers and payroll managers can create a loan for an employee from <InlineCode>Loans</InlineCode>.</p>
            <Table head={["Field", "Required", "Rule"]} rows={[["Employee", "Staff only", "Must belong to your organisation"], ["Loan type", "Yes", "Active, approved type"], ["Amount", "Yes", "Above zero, within the type's maximum"], ["Monthly deduction", "Yes", "Above zero, within the deduction limit"], ["Start date", "Yes", "First period from which payroll may deduct"], ["End date", "No", "For reference only, it does not stop deductions"], ["Purpose", "No", "Free text"]]} />
            <p>A loan created by staff can override the interest rate through the API. Otherwise the loan type&apos;s rate is used. A successful application goes straight to <strong>Validated</strong> and the line manager is emailed.</p>
          </Section>

          <Section id="validation" title="Validation rules">
            <p>Checks run in this order when an employer loan is submitted:</p>
            <Table head={["Check", "If it fails"]} rows={[["Loans are enabled", "Refused, nothing saved"], ["Required fields, valid loan type, amount above zero", "Refused, nothing saved"], ["Employee has a payroll record", "Refused, affordability cannot be checked"], ["Monthly deduction within the limit", "Refused, with the maximum shown"], ["Employee is active or on probation", "Saved as System rejected"], ["Minimum employment period since hire date", "Saved as System rejected"], ["No open loan of the same type", "Saved as System rejected"], ["Amount within the type's maximum", "Saved as System rejected"]]} />
            <p>An open loan is one that is pending, validated, manager approved, HR approved, Finance approved or active.</p>
            <Callout kind="note" title="New employees">Someone who has never been in a payrun cannot take a loan yet, because there is no pay to measure against.</Callout>
          </Section>

          <Section id="limits" title="Deduction limits">
            <p>Two limits apply, based on the latest regular payroll record (finalized first):</p>
            <Bullets items={["Threshold: employer loan instalments cannot exceed the company percentage (at most 50%) of pay left after other deductions, including check-off.", "Two-thirds rule: all deductions together cannot exceed two thirds of the month's wages.", "Wages exclude reimbursements and advance payouts.", "Instalments already committed to open loans are subtracted from what is available."]} />
            <p>The employer loan limit is checked on application, on editing the instalment, at disbursement and on admin direct approval.</p>
            <p>Example for basic pay of KSh 60,000 with statutory deductions of KSh 14,688.36 and a check-off of KSh 15,000:</p>
            <CodeBlock>{`Pay after statutory          45,311.64
Less check-off              -15,000.00  →  30,311.64
50% threshold                               15,155.82
Two-thirds room   40,000 - 14,688.36 - 15,000 = 10,311.64

Maximum employer instalment  = the lower figure = 10,311.64`}</CodeBlock>
          </Section>

          <Section id="approvals" title="Approval workflow">
            <Table head={["Step", "Needs status", "Who", "Result"]} rows={[["Manager", "Validated", "Line manager, HR manager, admin", "Manager approved or rejected"], ["HR", "Manager approved", "HR manager, admin", "HR approved, Finance approved, rejected or compliance review"], ["Finance", "HR approved", "Finance manager, admin", "Finance approved or rejected"], ["Disbursement", "Finance approved", "Finance manager, payroll manager, admin", "Approved (active)"]]} />
            <Bullets items={["Department managers can act only on their direct reports.", "Every rejection at manager, HR or Finance level needs a reason.", "At HR approval, a loan at or below the finance threshold (or with no threshold) skips Finance.", "Admins can also approve or reject directly, skipping the steps. Direct approval still checks the deduction limit."]} />
            <Callout kind="warning" title="Compliance review has no exit">HR can flag a manager-approved loan for review, but there is currently no action that releases it. It can only be approved or rejected directly by an admin through the API.</Callout>
          </Section>

          <Section id="disbursement" title="Disbursement">
            <p>Disbursement records that the money is being paid and switches the loan on. It asks for:</p>
            <Bullets items={["Disbursement date: defaults to today.", "Monthly deduction: required if the loan has none, and checked against the limit again.", "End date: optional."]} />
            <p>PayKe records the disbursement; it does not send the money. Payroll starts deducting from the first period that ends on or after the start date.</p>
          </Section>

          <Section id="appeals" title="Appeals">
            <Bullets items={["Only the loan's owner can appeal, from My Loans, and a reason is required.", "Allowed for manager, HR, Finance, system and final rejections.", "Only one appeal can be pending per loan.", "Appeals are not available for check-off loans or while loans are switched off."]} />
            <p>An admin or HR manager reviews with a decision and a reason. <strong>Upheld</strong> makes the loan Rejected. <strong>Overturned</strong> returns it to Manager approved, ready for HR.</p>
            <Callout kind="warning" title="Review is API only">The screens have no appeal review action yet. Use the review endpoint listed below. An HR Approve button shown on an appealed loan will not work.</Callout>
          </Section>

          <Section id="editing" title="Editing & deleting">
            <Bullets items={["Only pending or validated employer loans can be edited (amount, instalment, interest rate, dates, purpose), through the API.", "Changing the amount resets the balance and respects the type's maximum. Changing the instalment re-checks the limit.", "Only pending or validated employer loans can be deleted, by an admin or HR manager.", "Check-off loans are never edited or deleted this way."]} />
          </Section>

          <Section id="checkoff" title="Adding a check-off loan" eyebrow="Check-off loans">
            <p>Admins and HR managers choose <strong>Check-off loan</strong> in Create Loan. Employees choose it when applying from My Loans.</p>
            <Table head={["Field", "Rule"]} rows={[["Lender's name", "Required, up to 120 characters"], ["Loan number", "Required, up to 60 characters, not repeated for the same lender"], ["Loan amount", "Above zero"], ["Monthly deduction", "Above zero and within the limit"], ["Number of months", "Whole number from 1 to 240"], ["First deduction date", "Required, a valid date"], ["Check-off form", "Required. PDF, JPG or PNG, 5 MB at most"]]} />
            <Bullets items={["The employee must be active or on probation and have a payroll record.", "The instalment, plus other pending or active check-offs, must fit both the threshold and two-thirds rule.", "An employee may hold several check-off loans, including several from one lender.", "A rejected loan number may be submitted again.", "Payroll deducts monthly deduction times number of months, which covers the lender's interest. This may be more than the loan amount."]} />
          </Section>

          <Section id="checkoff-manage" title="Approving & managing">
            <p>Every check-off starts as Pending. Only an admin can act on it, from the row menu:</p>
            <Table head={["Action", "When", "Reason", "Effect"]} rows={[["Approve", "Pending", "Not needed", "Becomes active. Limits are checked again"], ["Reject", "Pending", "Required", "Becomes rejected"], ["Edit terms", "Pending or active", "Required", "New loan number, amount, instalment and months left. Balance is recalculated and arrears cleared"], ["Stop deductions", "Active", "Required", "For early settlement or cancellation"]]} />
            <p>The uploaded form can be viewed from the loan drawer by admins, HR managers and the employee concerned.</p>
            <Callout kind="warning" title="Reprocess draft payruns">After editing or stopping a loan, reprocess any payrun not yet finalized. It still holds the old figure.</Callout>
          </Section>

          <Section id="payroll" title="Payroll deductions" eyebrow="Repayment">
            <p>Processing a payrun plans the deductions. Balances only change when the payrun is <strong>finalized</strong>.</p>
            <Bullets items={["Included: approved loans with a balance, a monthly deduction and a start date on or before the period end.", "Check-off is taken first, in order of admin approval, limited by the two-thirds rule.", "Employer loans take what is left, oldest start date first, within the threshold and two-thirds rule.", "Interest on employer loans is balance × annual rate ÷ 12, added each month.", "Anything not collected becomes arrears and is added to the next deduction.", "The last instalment is only what is still owed, then the loan is marked Repaid."]} />
            <p>Payslips show check-off as <InlineCode>Check-off: Lender (Loan number)</InlineCode> and employer loans under the loan type name.</p>
            <p>Three check-off loans with KSh 25,311.64 of room are paid like this:</p>
            <Table head={["Lender", "Instalment", "Deducted", "Carried forward"]} rows={[["SACCO A", "10,000.00", "10,000.00", "0.00"], ["Bank B", "8,000.00", "8,000.00", "0.00"], ["SACCO C", "12,000.00", "7,311.64", "4,688.36"]]} />
          </Section>

          <Section id="manual" title="Manual repayments">
            <p>Admins, finance managers, payroll managers and payroll officers can record a payment made outside payroll on an active loan.</p>
            <Bullets items={["Amount and repayment date are required.", "Amount must be above zero and no more than the balance.", "Notes are optional.", "It reduces the balance and any arrears, and marks the loan Repaid at zero."]} />
            <p>Repayment history lists every payroll and manual payment with date, amount, balance after, method and who recorded it.</p>
          </Section>

          <Section id="progress" title="Tracking progress">
            <p>The loan drawer shows amount, balance, total repaid, a progress bar, the approval timeline and rejection reasons. For active loans it also shows <strong>months left</strong> and the expected payoff month.</p>
            <p>Months left is a projection: it assumes every future instalment is collected in full and allows for interest and current arrears. If the instalment would never clear the balance, a warning appears instead.</p>
            <p>Check-off loans also show lender, loan number, instalment, number of months, total to deduct, last change reason and the form.</p>
          </Section>

          <Section id="permissions" title="Who can do what" eyebrow="Access">
            <p>Every request is limited to the user&apos;s organisation.</p>
            <Table head={["Role", "Can see", "Can do"]} rows={[["Admin", "All loans", "Everything, including check-off approval and settings"], ["HR manager", "All loans", "Create, edit, delete, manager and HR steps, review appeals, add check-off"], ["HR officer", "All in the list, team loans individually", "View"], ["Finance manager", "All loans", "Finance step, disburse, record repayments"], ["Payroll manager", "All loans", "Create and edit employer loans, disburse, record repayments"], ["Payroll officer", "All loans", "Record repayments, view"], ["Auditor", "All loans", "View"], ["Department manager", "Direct reports", "Manager approve or reject"], ["Employee", "Own loans", "Apply, add check-off, appeal, view"], ["Super admin", "No organisation loans", "None"]]} />
            <Callout kind="warning" title="Department managers without reports">A department manager with no active direct reports currently sees all loans in the list.</Callout>
          </Section>

          <Section id="notifications" title="Notifications">
            <p>Employer loans create an in-app notification for the employee, plus an email where one is on file, when a loan is submitted, approved, rejected, flagged, disbursed, fully repaid by manual payment, or an appeal is decided.</p>
            <Bullets items={["Line manager: emailed about a new application.", "HR managers: emailed when a manager approves, and when an appeal is submitted or overturned.", "Finance managers: emailed when a loan exceeds the finance threshold."]} />
            <p>Check-off loans do not send notifications, and no notice is sent when payroll clears a loan.</p>
          </Section>

          <Section id="finding" title="Finding loans" eyebrow="Reference">
            <p>The Loans page shows totals for loaned, repaid and outstanding amounts, and counts by status. These follow your filters and include check-off loans.</p>
            <Bullets items={["Search by any part of the employee's name or staff number. Every word typed must match.", "Filter by source (employer or check-off), loan type, status, start month and start year."]} />
          </Section>

          <Section id="api" title="API endpoints">
            <p>All paths start with <InlineCode>/api/v1/organizations/{"{org_id}"}</InlineCode> and require authentication.</p>
            <Table head={["Method", "Path", "Purpose"]} rows={[["GET", "/loans", "List with filters: page, per_page, name, source, status, config_id, employee_id, month, year"], ["POST", "/loans", "Create an employer loan"], ["GET", "/loans/{id}", "One loan"], ["PUT, PATCH", "/loans/{id}", "Edit"], ["DELETE", "/loans/{id}", "Delete"], ["GET, POST", "/employees/{id}/loans", "Employee history, or apply"], ["GET", "/loan-types", "Active loan types"], ["GET, PUT", "/loan-settings", "Settings and maximum instalments"], ["POST", "/loans/{id}/manager-approve, manager-reject", "Manager step"], ["POST", "/loans/{id}/hr-approve, hr-reject, hr-flag-compliance", "HR step"], ["POST", "/loans/{id}/finance-approve, finance-reject", "Finance step"], ["POST", "/loans/{id}/disburse", "Activate"], ["POST", "/loans/{id}/approve, reject", "Admin direct decision"], ["POST", "/loans/{id}/appeal", "Appeal (appeal_reason)"], ["POST", "/loans/{id}/appeal/review", "decision: upheld or overturned, plus reason"], ["GET, POST", "/loans/{id}/repayments", "History, or record a payment"], ["POST", "/loans/check-off", "Add check-off (multipart)"], ["POST", "/loans/{id}/check-off/approve, reject, update, stop", "Admin actions"], ["GET", "/loans/{id}/check-off/form", "Download the form"]]} />
            <p>Rejections take <InlineCode>rejection_reason</InlineCode>. Check-off actions take <InlineCode>reason</InlineCode>.</p>
          </Section>

          <Section id="troubleshooting" title="Troubleshooting">
            <Answers items={[["There is no payroll record for this employee yet", "Include the employee in a regular payrun first."], ["Monthly deduction is above the limit", "Lower the instalment to the maximum shown. Existing loans reduce what is available."], ["Employee already has an active or pending loan of this type", "Wait until it is repaid, or choose another type."], ["Minimum employment period not met", "Check the hire date and the loan type's required months."], ["Loans are switched off in company settings", "The admin must enable loans. Check-off is not affected."], ["This loan number is already recorded for this lender", "Find the existing record and edit it."], ["The check-off form will not upload", "Use a PDF, JPG or PNG of 5 MB or less."], ["A loan was not deducted", "Check it is Approved, the start date is within the period, it has a monthly deduction, and pay left room for it."], ["Failed to fetch loans after an update", "Confirm the database migration has been run, then read the server log."]]} />
          </Section>

          <Section id="faq" title="FAQ">
            <Answers items={[["Can an employee have more than one loan?", "Yes: one open employer loan per type, and any number of check-off loans that fit the limits."], ["What happens when pay is too low?", "Check-off is paid first, employer loans are reduced, and the shortfall is carried forward."], ["Does switching loans off stop deductions?", "No. Running loans are still recovered."], ["Can a check-off loan be settled early?", "Yes. An admin stops the deductions and gives a reason."], ["Why is the payoff month later than expected?", "A short deduction adds arrears, which moves the projection."]]} />
          </Section>
        </main>

        {/* ─── RIGHT TOC ─── */}
        <aside className="hidden xl:block w-56 shrink-0 sticky top-14 h-[calc(100vh-56px)] overflow-y-auto py-10 pl-2">
          <p className="text-xs font-bold uppercase tracking-widest text-gray-400 mb-3">
            On this page
          </p>
          <ul className="space-y-2 text-[13px]">
            {FLAT_IDS.map((id) => {
              const label = NAV.flatMap((g) => g.items).find((i) => i.id === id)?.label;
              const active = activeId === id;
              return (
                <li key={id}>
                  <a
                    href={`#${id}`}
                    className="block transition-colors"
                    style={{ color: active ? PURPLE : "#9ca3af", fontWeight: active ? 600 : 400 }}
                  >
                    {label}
                  </a>
                </li>
              );
            })}
          </ul>
        </aside>
      </div>

      {/* ─── FOOTER ─── */}
      <footer className="border-t border-gray-100 mt-10">
        <div className="max-w-7xl mx-auto px-6 py-8 flex flex-col md:flex-row items-center justify-between gap-3">
          <p className="text-xs text-gray-500">
            &copy; {new Date().getFullYear()} PayKe LTD · The Pinnacle Building, 5th Floor,
            Nairobi, Kenya
          </p>
          <button
            onClick={navigateHome}
            className="text-xs font-semibold px-3 py-1.5 rounded-md text-white hover:opacity-90 transition-all"
            style={{ backgroundColor: PURPLE_DARK }}
          >
            Back to site
          </button>
        </div>
      </footer>
    </div>
  );
}