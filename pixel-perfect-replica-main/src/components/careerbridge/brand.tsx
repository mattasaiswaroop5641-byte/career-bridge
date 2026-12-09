import { BriefcaseBusiness } from "lucide-react";
export function Brand() {
  return (
    <span className="brand">
      <span className="brand-mark">
        <BriefcaseBusiness size={21} strokeWidth={2.1} />
      </span>
      <span>
        Career<span className="text-primary">Bridge</span>
      </span>
    </span>
  );
}
