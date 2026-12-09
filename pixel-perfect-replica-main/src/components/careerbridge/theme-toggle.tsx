import { Moon, Sun } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useTheme } from "@/context/theme-context";

interface ThemeToggleProps {
  compact?: boolean;
  className?: string;
}

export function ThemeToggle({ compact = false, className }: ThemeToggleProps) {
  const { theme, toggleTheme } = useTheme();
  const isDark = theme === "dark";
  const label = isDark ? "Switch to light theme" : "Switch to dark theme";

  return (
    <Button
      type="button"
      variant="outline"
      size={compact ? "icon" : "sm"}
      onClick={toggleTheme}
      aria-label={label}
      aria-pressed={isDark}
      title={label}
      className={className}
    >
      {isDark ? (
        <Sun key="sun" size={16} className="cb-theme-icon" />
      ) : (
        <Moon key="moon" size={16} className="cb-theme-icon" />
      )}
      {!compact && <span>{isDark ? "Light" : "Dark"}</span>}
    </Button>
  );
}
