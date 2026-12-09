import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, CheckCheck, Loader2, MessageSquare, RefreshCw, Send, Sparkles, X } from "lucide-react";
import { useEffect, useRef, useState, type FormEvent, type KeyboardEvent } from "react";
import { Button } from "@/components/ui/button";
import { apiErrorMessage } from "@/services/api-client";
import { employerApi } from "@/services/employer-api";
import { studentApi } from "@/services/student-api";
import type { InterviewChatThread } from "@/types/careerbridge";

interface InterviewChatWindowProps {
  applicationId: number;
  role: "employer" | "student";
  open?: boolean;
  onClose?: () => void;
  embedded?: boolean;
}

const HR_QUICK_PROMPTS = [
  "Congratulations on being shortlisted! Are you ready to start your online interview now?",
  "Can you walk me through a challenging project from your resume?",
  "What tech stack or tools are you most comfortable working with daily?",
];

export function InterviewChatWindow({
  applicationId,
  role,
  open = true,
  onClose,
  embedded = false,
}: InterviewChatWindowProps) {
  const queryClient = useQueryClient();
  const [draft, setDraft] = useState("");
  const [sending, setSending] = useState(false);
  const [sendError, setSendError] = useState<string | null>(null);
  const feedEndRef = useRef<HTMLDivElement>(null);

  const queryKey = ["interview-chat", role, applicationId];

  const chatQuery = useQuery<InterviewChatThread>({
    queryKey,
    queryFn: () =>
      role === "employer"
        ? employerApi.getInterviewChat(applicationId)
        : studentApi.getInterviewChat(applicationId),
    enabled: open && applicationId > 0,
    refetchInterval: open ? 4000 : false,
    retry: false,
  });

  const thread = chatQuery.data;
  const messages = thread?.messages ?? [];

  useEffect(() => {
    if (open && messages.length > 0 && typeof feedEndRef.current?.scrollIntoView === "function") {
      feedEndRef.current.scrollIntoView({ behavior: "smooth" });
    }
  }, [open, messages.length]);

  if (!open) {
    return null;
  }

  const handleSend = async (e?: FormEvent) => {
    e?.preventDefault();
    const trimmed = draft.trim();
    if (!trimmed || sending) return;

    setSending(true);
    setSendError(null);
    try {
      const updated =
        role === "employer"
          ? await employerApi.sendInterviewMessage(applicationId, trimmed)
          : await studentApi.sendInterviewMessage(applicationId, trimmed);
      queryClient.setQueryData(queryKey, updated);
      setDraft("");
    } catch (err) {
      setSendError(apiErrorMessage(err));
    } finally {
      setSending(false);
    }
  };

  const handleKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === "Enter" && !e.shiftKey) {
      e.preventDefault();
      void handleSend();
    }
  };

  const chatSurface = (
    <div
      className={
        embedded
          ? "cb-animate-in rounded-xl border border-primary/30 bg-card shadow-sm overflow-hidden flex flex-col"
          : "cb-animate-in w-full max-w-2xl rounded-xl border border-border bg-card shadow-2xl overflow-hidden flex flex-col max-h-[85vh]"
      }
      role="region"
      aria-label="Online Interview Chat Window"
    >
      {/* Chat Header */}
      <div className="flex items-center justify-between gap-3 border-b border-border bg-accent/60 px-4 py-3">
        <div className="flex items-center gap-2.5 min-w-0">
          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground">
            <MessageSquare size={18} />
          </span>
          <div className="min-w-0">
            <div className="flex items-center gap-2 flex-wrap">
              <h3 className="text-sm font-bold text-foreground truncate">
                {thread
                  ? role === "employer"
                    ? `Interview: ${thread.candidate_name}`
                    : `Interview with ${thread.company_name}`
                  : "Online Interview Chat"}
              </h3>
              <span className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                <span className="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse" />
                Live Online Interview
              </span>
            </div>
            <p className="text-xs text-muted-foreground truncate">
              {thread ? `${thread.job_title} · Auto-syncing every 4s` : "Loading interview room..."}
            </p>
          </div>
        </div>

        <div className="flex items-center gap-1.5 shrink-0">
          <Button
            type="button"
            variant="ghost"
            size="icon"
            onClick={() => void chatQuery.refetch()}
            aria-label="Refresh interview messages"
            title="Refresh messages"
          >
            <RefreshCw size={15} className={chatQuery.isFetching ? "animate-spin" : ""} />
          </Button>
          {onClose && (
            <Button
              type="button"
              variant="ghost"
              size="icon"
              onClick={onClose}
              aria-label="Close interview chat window"
            >
              <X size={16} />
            </Button>
          )}
        </div>
      </div>

      {/* Messages Feed */}
      <div
        className={
          embedded
            ? "flex-1 overflow-y-auto p-4 space-y-3 min-h-[260px] max-h-[400px] bg-background/50"
            : "flex-1 overflow-y-auto p-4 space-y-3 min-h-[300px] max-h-[52vh] bg-background/50"
        }
      >
        {chatQuery.isLoading ? (
          <div className="flex items-center justify-center gap-2 py-10 text-xs text-muted-foreground">
            <Loader2 size={16} className="animate-spin" /> Opening online interview room...
          </div>
        ) : chatQuery.isError ? (
          <div className="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-xs text-destructive">
            {apiErrorMessage(chatQuery.error)}
          </div>
        ) : messages.length === 0 ? (
          <div className="py-8 text-center space-y-3">
            <div className="inline-flex h-10 w-10 items-center justify-center rounded-full bg-primary/10 text-primary">
              <Sparkles size={18} />
            </div>
            <div className="space-y-1">
              <p className="text-sm font-semibold text-foreground">
                {role === "employer"
                  ? "Candidate shortlisted! Start the online interview."
                  : "You have been shortlisted for an online interview!"}
              </p>
              <p className="text-xs text-muted-foreground max-w-md mx-auto">
                {role === "employer"
                  ? "Send your opening question or interview schedule below to begin chatting with this candidate."
                  : "Send a greeting or wait here for HR's interview questions — messages sync automatically."}
              </p>
            </div>
          </div>
        ) : (
          messages.map((msg) => {
            const isMine = msg.sender_role === role;
            return (
              <div
                key={msg.id}
                className={`flex flex-col ${isMine ? "items-end" : "items-start"}`}
              >
                <div className="mb-1 flex items-center gap-1.5 text-[10px] text-muted-foreground px-1">
                  <span className="font-semibold text-foreground/80">
                    {isMine ? "You" : msg.sender_name}
                  </span>
                  <span className="uppercase tracking-wider">
                    ({msg.sender_role === "employer" ? "HR" : "Candidate"})
                  </span>
                </div>
                <div
                  className={
                    isMine
                      ? "max-w-[82%] rounded-2xl rounded-br-sm bg-primary px-3.5 py-2 text-xs text-primary-foreground shadow-sm whitespace-pre-wrap"
                      : "max-w-[82%] rounded-2xl rounded-bl-sm border border-border bg-card px-3.5 py-2 text-xs text-foreground shadow-sm whitespace-pre-wrap"
                  }
                >
                  {msg.message}
                </div>
                <div className="mt-1 flex items-center gap-1 text-[10px] text-muted-foreground px-1">
                  <span>{msg.created_at}</span>
                  {isMine &&
                    (msg.read_at ? (
                      <span className="inline-flex items-center gap-0.5 text-primary">
                        <CheckCheck size={11} /> Read
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-0.5">
                        <Check size={11} /> Sent
                      </span>
                    ))}
                </div>
              </div>
            );
          })
        )}
        <div ref={feedEndRef} />
      </div>

      {/* HR Quick Interview Starter Chips */}
      {role === "employer" && thread?.can_chat !== false && (
        <div className="border-t border-border bg-secondary/20 px-4 py-2 flex flex-wrap gap-1.5">
          {HR_QUICK_PROMPTS.map((prompt) => (
            <button
              key={prompt}
              type="button"
              onClick={() => setDraft(prompt)}
              className="text-[11px] rounded-full border border-border bg-background px-2.5 py-1 text-muted-foreground hover:text-foreground hover:border-primary/50 transition-colors text-left"
            >
              + {prompt.slice(0, 48)}...
            </button>
          ))}
        </div>
      )}

      {/* Composer */}
      <form
        onSubmit={(e) => void handleSend(e)}
        className="border-t border-border bg-card p-3 space-y-2"
      >
        {sendError && (
          <p role="alert" className="text-xs text-destructive">
            {sendError}
          </p>
        )}
        {thread && !thread.can_chat ? (
          <p className="text-xs text-muted-foreground py-1">
            Interview messaging is active only while the application status is{" "}
            <strong>shortlisted</strong> (current status: {thread.status}).
          </p>
        ) : (
          <div className="flex items-end gap-2">
            <textarea
              rows={2}
              value={draft}
              onChange={(e) => setDraft(e.target.value)}
              onKeyDown={handleKeyDown}
              maxLength={2000}
              placeholder={
                role === "employer"
                  ? "Type an interview question, live call link, or message (Enter to send)..."
                  : "Type your interview response (Enter to send)..."
              }
              className="flex-1 resize-none rounded-lg border border-border bg-background px-3 py-2 text-xs focus-visible:outline-hidden focus-visible:ring-1 focus-visible:ring-ring"
            />
            <Button type="submit" size="sm" disabled={sending || !draft.trim()}>
              {sending ? <Loader2 size={14} className="animate-spin" /> : <Send size={14} />}
              Send
            </Button>
          </div>
        )}
      </form>
    </div>
  );

  if (embedded) {
    return chatSurface;
  }

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/55 backdrop-blur-xs p-4"
      role="dialog"
      aria-modal="true"
      aria-label="Online Interview Chat Dialog"
    >
      {chatSurface}
    </div>
  );
}
