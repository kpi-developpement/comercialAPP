"use client";

import { Suspense } from "react";
import { useSearchParams } from "next/navigation";
import { ClientFileView } from "@/features/tiers/components/ClientFileView";

/** Fiche (export statique) : l'identifiant est lu dans l'URL, ex. ?id=12 */
function Fiche() {
  const id = Number(useSearchParams().get("id"));
  if (!Number.isFinite(id) || id <= 0) return null;
  return <ClientFileView id={id} />;
}

export default function Page() {
  return (
    <Suspense fallback={null}>
      <Fiche />
    </Suspense>
  );
}
