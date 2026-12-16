import type { NextConfig } from "next";

/**
 * Export statique : le site est servi tel quel par l'hébergement PHP (IONOS),
 * l'API PHP répond sur le même domaine (/api/v1/...).
 */
const nextConfig: NextConfig = {
  output: "export",
  trailingSlash: true,
  images: { unoptimized: true },
  reactStrictMode: true,
  poweredByHeader: false,
};

export default nextConfig;
