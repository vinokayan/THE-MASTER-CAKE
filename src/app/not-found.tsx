import { ButtonLink } from "@/components/Button";
export default function NotFound() {
  return <div className="container page-space state-panel"><p className="eyebrow">PAGE NOT FOUND</p><h1>This one isn’t on the menu.</h1><p>The page or product may no longer be available.</p><ButtonLink href="/products">Back to the bakery</ButtonLink></div>;
}
