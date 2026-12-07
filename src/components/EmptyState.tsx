import { ButtonLink } from "./Button";
import { Icon } from "./Icon";

export function EmptyState({ title = "Nothing here just yet", description = "The catalog is being prepared. Please check back soon.", reset = false }: { title?: string; description?: string; reset?: boolean }) {
  return <div className="state-panel"><Icon name="wheat" width="36" height="36" /><h2>{title}</h2><p>{description}</p>{reset && <ButtonLink href="/products" variant="secondary">Clear filters</ButtonLink>}</div>;
}
