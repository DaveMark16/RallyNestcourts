// Server-side camelRun check using the Claude Managed Agents-compatible API.
// Run with: npm run camelrun:check
// Needs a camelRun tenant key (cr_live_...) in CAMELRUN_API_KEY.

import Anthropic from "@anthropic-ai/sdk";

const BASE_URL = "https://run.camelai.com/anthropic"; // no /v1: the SDK adds it
const apiKey = process.env.CAMELRUN_API_KEY;

if (!apiKey) {
  console.error("CAMELRUN_API_KEY is not set. Add your camelRun tenant key (cr_live_...) to the environment or .env, then run again.");
  process.exit(1);
}

const client = new Anthropic({ baseURL: BASE_URL, apiKey });

const TURN_TIMEOUT_MS = 180000;

function textOf(content) {
  if (!Array.isArray(content)) return "";
  return content
    .filter((b) => b && b.type === "text")
    .map((b) => b.text || "")
    .join("")
    .trim();
}

// Send one user.message and wait until the session goes idle.
async function runTurn(sessionId, prompt) {
  const stream = await client.beta.sessions.events.stream(sessionId, {
    event_deltas: ["agent.message"],
  });

  const replies = [];
  const errors = [];
  let idle = null;

  const timer = setTimeout(() => stream.controller.abort(), TURN_TIMEOUT_MS);

  try {
    await client.beta.sessions.events.send(sessionId, {
      events: [{ type: "user.message", content: [{ type: "text", text: prompt }] }],
    });

    for await (const ev of stream) {
      if (ev.type === "agent.message") {
        const text = textOf(ev.content);
        if (text) replies.push(text);
      } else if (ev.type === "session.error") {
        const e = ev.error || {};
        errors.push(e.message || e.type || "unknown error");
      } else if (ev.type === "session.status_idle") {
        idle = ev;
        break;
      } else if (ev.type === "session.status_terminated") {
        errors.push("session terminated");
        break;
      }
    }
  } finally {
    clearTimeout(timer);
    stream.controller.abort();
  }

  const reply = replies.join("\n").trim();
  const stopReason = idle && idle.stop_reason ? idle.stop_reason.type : null;

  if (errors.length > 0) {
    throw new Error("Turn failed with session error: " + errors.join("; "));
  }
  if (!idle) {
    throw new Error("Session did not reach idle before the timeout.");
  }
  if (!reply) {
    throw new Error("No agent.message reply (stop_reason: " + stopReason + ").");
  }
  if (stopReason !== "end_turn") {
    throw new Error("Session stopped without ending the turn cleanly (stop_reason: " + stopReason + ").");
  }

  return { reply, stopReason };
}

async function main() {
  const env = await client.beta.environments.create({
    name: "rallynest-camelrun-check",
    config: { type: "cloud" },
  });

  const agent = await client.beta.agents.create({
    name: "RallyNest Helper",
    model: "claude-sonnet-5-5",
    tools: [{ type: "agent_toolset_20260401" }],
  });

  const session = await client.beta.sessions.create({
    agent: agent.id,
    environment_id: env.id,
  });

  console.log("environment: " + env.id);
  console.log("agent: " + agent.id);
  console.log("session: " + session.id + " (camelRun agent " + (session.camelrun_agent_key || "n/a") + ")");

  const first = await runTurn(
    session.id,
    "Remember this code word for the next message: ACE7. Reply with only: READY",
  );
  console.log("first reply (" + first.stopReason + "): " + first.reply);

  const followUp = await runTurn(
    session.id,
    "What code word did I ask you to remember? Reply with only the code word.",
  );
  console.log("follow-up reply (" + followUp.stopReason + "): " + followUp.reply);

  if (!/ace7/i.test(followUp.reply)) {
    throw new Error("The follow-up reply did not use the code word from the first turn, so the session did not keep context.");
  }

  console.log("OK: test reply and in-session follow-up both succeeded.");
}

main().catch((err) => {
  console.error("camelRun check failed: " + (err && err.message ? err.message : err));
  process.exit(1);
});
