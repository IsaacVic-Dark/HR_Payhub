import { StatCard } from "@/components/stat-card";

interface CardDetail {
  title: string;
  value: string;
  /** Text beside the top-right icon. */
  change: string;
  /** No longer shown; kept so existing pages still type-check. */
  changeIcon: React.ReactNode;
  /** Footer header. */
  description: string;
  /** Footer description. */
  footerText: React.ReactNode;
  icon?: React.ElementType;
}

interface SectionCardsProps {
  details: CardDetail[];
  loading?: boolean;
  error?: string | null;
  single?: boolean;
}

export function SectionCards({ details, single }: SectionCardsProps) {
  const cards = details.map((d, index) => (
    <StatCard
      key={index}
      title={d.title}
      value={d.value}
      icon={d.icon}
      iconText={d.change}
      footerTitle={d.description}
      footerDescription={d.footerText}
    />
  ));

  if (single) return <>{cards}</>;

  return (
    <div className="grid auto-rows-fr grid-cols-2 gap-3 px-4 md:grid-cols-3 lg:grid-cols-4 lg:px-6 xl:group-data-[state=collapsed]/sidebar:grid-cols-5">
      {cards}
    </div>
  );
}

export type { CardDetail };
