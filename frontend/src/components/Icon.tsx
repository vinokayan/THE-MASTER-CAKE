import type { SVGProps } from "react";

const paths = {
  arrow: <><path d="M4 12h15M13 5l7 7-7 7" /></>,
  search: <><circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 5 5" /></>,
  user: <><circle cx="12" cy="8" r="4" /><path d="M4 21v-2a8 8 0 0 1 16 0v2" /></>,
  menu: <><path d="M4 6h16M4 12h16M4 18h16" /></>,
  close: <path d="m6 6 12 12M6 18 18 6" />,
  bag: <><path d="M5 7h14l1 14H4L5 7Z" /><path d="M8 8V6a4 4 0 0 1 8 0v2" /></>,
  wheat: <><path d="M12 22V3m0 6C5 9 5 4 5 4s7 0 7 5Zm0 7c-7 0-7-5-7-5s7 0 7 5Zm0-4c7 0 7-5 7-5s-7 0-7 5Zm0 7c7 0 7-5 7-5s-7 0-7 5Z" /></>,
  check: <path d="m5 12 4 4L19 6" />,
};
export function Icon({ name, ...props }: SVGProps<SVGSVGElement> & { name: keyof typeof paths }) {
  return <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>{paths[name]}</svg>;
}
