/** What one Slack card says about its address, and whether a test can go out. The test uses what is saved, so unsaved words come first. */
export function slackState(channel, typed) {
  const words = typed.trim(), saved = channel.webhook_url ?? "";
  if (words !== saved) {
    const bad = words && !words.startsWith("https://hooks.slack.com/");
    return {
      canTest: false, warn: !!bad,
      note: bad ? `This needs the address Slack gives, starting with https://hooks.slack.com/. A channel's name or link doesn't work here.${channel.channel === "shops" ? " Leave it empty to use the marketing and sales channel." : ""}` : "Save first, then send a test.",
    };
  }
  if (channel.uses === "own") return { canTest: true, warn: false, note: null };
  if (channel.uses === "marketing") return { canTest: true, warn: false, note: "Uses the address saved for Marketing & Sales. Nothing to fill in here." };
  return {
    canTest: false, warn: true,
    note: channel.channel === "shops" ? "No Slack address is saved yet, so nothing can be sent. Add one under Marketing & Sales, or here." : "No Slack address is saved yet, so nothing can be sent.",
  };
}
