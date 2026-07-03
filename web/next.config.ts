import type { NextConfig } from "next";

const platformDomain = process.env.NEXT_PUBLIC_PLATFORM_DOMAIN || "sasasend.app";

const nextConfig: NextConfig = {
  // Self-contained server bundle for a small production Docker image.
  output: "standalone",

  images: {
    remotePatterns: [
      {
        protocol: "https",
        hostname: "images.unsplash.com",
      },
    ],
  },

  // DEV ONLY: hosts allowed to load dev-server assets when simulating
  // white-label domains locally (e.g. mapping a tenant's bought domain to
  // 127.0.0.1). Tenant domains come from env so no client name lives in
  // code. Irrelevant in production builds.
  allowedDevOrigins: [
    `*.${platformDomain}`,
    ...(process.env.DEV_TENANT_ORIGINS?.split(",").map((s) => s.trim()).filter(Boolean) ?? []),
  ],
};

export default nextConfig;
