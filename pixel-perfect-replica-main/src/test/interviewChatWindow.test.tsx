import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { InterviewChatWindow } from "@/components/careerbridge/interview-chat-window";
import { employerApi } from "@/services/employer-api";
import { studentApi } from "@/services/student-api";
import type { InterviewChatThread } from "@/types/careerbridge";

describe("InterviewChatWindow", () => {
  it("renders HR interview chat thread and sends new question", async () => {
    const initialThread: InterviewChatThread = {
      application_id: 42,
      job_id: 7,
      job_title: "Full Stack Engineer",
      company_name: "Acme Tech",
      candidate_name: "Riya Candidate",
      status: "shortlisted",
      can_chat: true,
      messages: [
        {
          id: 1,
          application_id: 42,
          sender_user_id: 10,
          sender_role: "employer",
          sender_name: "HR Lead",
          message: "Welcome to your online interview!",
          read_at: "2026-12-08 14:00:00",
          created_at: "2026-12-08 13:59:00",
        },
      ],
    };

    const updatedThread: InterviewChatThread = {
      ...initialThread,
      messages: [
        ...initialThread.messages,
        {
          id: 2,
          application_id: 42,
          sender_user_id: 10,
          sender_role: "employer",
          sender_name: "HR Lead",
          message: "Tell me about your React experience.",
          read_at: null,
          created_at: "2026-12-08 14:01:00",
        },
      ],
    };

    const getSpy = vi.spyOn(employerApi, "getInterviewChat").mockResolvedValue(initialThread);
    const sendSpy = vi.spyOn(employerApi, "sendInterviewMessage").mockResolvedValue(updatedThread);

    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={qc}>
        <InterviewChatWindow applicationId={42} role="employer" open />
      </QueryClientProvider>,
    );

    expect(await screen.findByText("Welcome to your online interview!")).toBeInTheDocument();
    expect(screen.getByText(/Interview: Riya Candidate/i)).toBeInTheDocument();

    const input = screen.getByPlaceholderText(/Type an interview question/i);
    fireEvent.change(input, { target: { value: "Tell me about your React experience." } });
    fireEvent.click(screen.getByRole("button", { name: /^Send$/i }));

    await waitFor(() => {
      expect(sendSpy).toHaveBeenCalledWith(42, "Tell me about your React experience.");
    });
    expect(await screen.findByText("Tell me about your React experience.")).toBeInTheDocument();

    getSpy.mockRestore();
    sendSpy.mockRestore();
  });

  it("renders embedded student interview chat thread cleanly", async () => {
    const thread: InterviewChatThread = {
      application_id: 42,
      job_id: 7,
      job_title: "Full Stack Engineer",
      company_name: "Acme Tech",
      candidate_name: "Riya Candidate",
      status: "shortlisted",
      can_chat: true,
      messages: [
        {
          id: 1,
          application_id: 42,
          sender_user_id: 10,
          sender_role: "employer",
          sender_name: "HR Lead",
          message: "Are you available now?",
          read_at: "2026-12-08 14:00:00",
          created_at: "2026-12-08 13:59:00",
        },
      ],
    };

    const getSpy = vi.spyOn(studentApi, "getInterviewChat").mockResolvedValue(thread);
    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });

    render(
      <QueryClientProvider client={qc}>
        <InterviewChatWindow applicationId={42} role="student" embedded />
      </QueryClientProvider>,
    );

    expect(await screen.findByText(/Interview with Acme Tech/i)).toBeInTheDocument();
    expect(screen.getByText("Are you available now?")).toBeInTheDocument();

    getSpy.mockRestore();
  });
});
