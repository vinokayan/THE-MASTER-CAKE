import type { NextConfig } from "next";

const origins = (process.env.MEDIA_ORIGINS ?? "http://localhost,http://127.0.0.1:8000")
  .split(",").map((origin) => new URL(origin.trim()));

const config: NextConfig = {
  poweredByHeader: false,
  images: {
    remotePatterns: origins.map((origin) => ({
      protocol: origin.protocol.slice(0, -1) as "http" | "https",
      hostname: origin.hostname,
      port: origin.port,
      pathname: "/**",
      search: "",
    })),
    dangerouslyAllowLocalIP: process.env.ALLOW_LOCAL_MEDIA === "true",
    formats: ["image/webp"],
    deviceSizes: [320, 375, 640, 768, 1024, 1440],
    imageSizes: [64, 96, 160],
    maximumRedirects: 0,
  },
  async headers() {
    return [{
      source: "/(.*)",
      headers: [
        { key: "X-Content-Type-Options", value: "nosniff" },
        { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
        { key: "X-Frame-Options", value: "DENY" },
        { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=()" },
        { key: "Content-Security-Policy", value: "object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'" },
      ],
    }];
  },
};
export default config;
