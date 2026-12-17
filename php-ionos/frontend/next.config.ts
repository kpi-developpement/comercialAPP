import type { NextConfig } from "next";

/**
 * Export statique : le site est servi tel quel par l'hébergement PHP (IONOS),
 * l'API PHP répond sur le même domaine (/api/v1/...).
 */
// Dossier du site sur l'hébergement (ex. "/ges" pour https://domaine/ges/), vide = racine du domaine.
const basePath = (process.env.NEXT_PUBLIC_BASE_PATH ?? "").replace(/\/$/, "");

const nextConfig: NextConfig = {
  output: "export",
  basePath: basePath || undefined,
  trailingSlash: true,
  images: { unoptimized: true },
  reactStrictMode: true,
  poweredByHeader: false,
};

export default nextConfig;
