import { useEffect, useState, type RefObject } from "react";

/**
 * Observe when an element enters the viewport for one-shot reveal animations.
 * Safely defaults to visible in environments without IntersectionObserver (e.g. SSR/jsdom).
 */
export function useRevealOnScroll<T extends HTMLElement>(ref: RefObject<T | null>): boolean {
  const [visible, setVisible] = useState<boolean>(() => {
    if (typeof window === "undefined" || typeof IntersectionObserver === "undefined") {
      return true;
    }
    return false;
  });

  useEffect(() => {
    if (visible) return;
    if (typeof window === "undefined" || typeof IntersectionObserver === "undefined") {
      setVisible(true);
      return;
    }
    const el = ref.current;
    if (!el) {
      setVisible(true);
      return;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((e) => e.isIntersecting)) {
          setVisible(true);
          observer.disconnect();
        }
      },
      { threshold: 0.12, rootMargin: "0px 0px -24px 0px" },
    );
    observer.observe(el);

    return () => observer.disconnect();
  }, [ref, visible]);

  return visible;
}

interface AnimatedCounterProps {
  value: number;
  durationMs?: number;
}

/**
 * Smooth ease-out count-up animation for dashboard & landing page stat counters.
 */
export function AnimatedCounter({ value, durationMs = 750 }: AnimatedCounterProps) {
  const [displayValue, setDisplayValue] = useState<number>(() => value);

  useEffect(() => {
    if (typeof window === "undefined" || typeof window.requestAnimationFrame !== "function") {
      setDisplayValue(value);
      return;
    }
    const reducedMotion =
      typeof window.matchMedia === "function" &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (reducedMotion || value <= 0) {
      setDisplayValue(value);
      return;
    }

    let rafId = 0;
    const start = performance.now();
    const tick = (now: number) => {
      const progress = Math.min(1, (now - start) / durationMs);
      const eased = 1 - Math.pow(1 - progress, 3);
      setDisplayValue(Math.round(value * eased));
      if (progress < 1) {
        rafId = window.requestAnimationFrame(tick);
      }
    };

    setDisplayValue(0);
    rafId = window.requestAnimationFrame(tick);
    return () => window.cancelAnimationFrame(rafId);
  }, [value, durationMs]);

  return <>{displayValue.toLocaleString()}</>;
}
