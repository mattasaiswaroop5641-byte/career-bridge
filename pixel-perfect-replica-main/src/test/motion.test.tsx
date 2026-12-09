import { render, screen } from "@testing-library/react";
import { useRef } from "react";
import { describe, expect, it, vi } from "vitest";
import { AnimatedCounter, useRevealOnScroll } from "@/components/careerbridge/motion";

function RevealProbe() {
  const ref = useRef<HTMLDivElement>(null);
  const visible = useRevealOnScroll(ref);
  return (
    <div ref={ref} data-testid="reveal-box" className={visible ? "is-visible" : ""}>
      Reveal content
    </div>
  );
}

describe("CareerBridge motion helpers", () => {
  it("renders AnimatedCounter immediately when reduced motion is preferred", () => {
    const originalMatchMedia = window.matchMedia;
    window.matchMedia = vi.fn().mockImplementation(() => ({
      matches: true,
      media: "(prefers-reduced-motion: reduce)",
      onchange: null,
      addListener: vi.fn(),
      removeListener: vi.fn(),
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      dispatchEvent: vi.fn(),
    }));

    render(<AnimatedCounter value={16} />);
    expect(screen.getByText("16")).toBeInTheDocument();

    window.matchMedia = originalMatchMedia;
  });

  it("reveals sections safely via useRevealOnScroll fallback when IntersectionObserver is unavailable", () => {
    render(<RevealProbe />);
    expect(screen.getByTestId("reveal-box")).toHaveClass("is-visible");
  });
});
