const base = (orgId: number) => `${process.env.NEXT_PUBLIC_BACKEND_API_URL}/organizations/${orgId}/loans`;

function authHeader(): Record<string, string> {
  const token = document.cookie.match(/(?:^|; )access_token=([^;]*)/)?.[1];
  return token ? { Authorization: `Bearer ${token}` } : {};
}

async function send(url: string, body: BodyInit, json = true) {
  try {
    const res = await fetch(url, {
      method: "POST",
      credentials: "include",
      // For uploads the browser must set Content-Type itself.
      headers: json ? { ...authHeader(), "Content-Type": "application/json" } : authHeader(),
      body,
    });
    const data = await res.json();
    return { success: res.ok, message: data.message as string };
  } catch {
    return { success: false, message: "Could not reach the server" };
  }
}

export const checkoffAPI = {
  create: (orgId: number, form: FormData) => send(`${base(orgId)}/check-off`, form, false),

  action: (orgId: number, loanId: number, action: "approve" | "reject" | "update" | "stop", body: object = {}) =>
    send(`${base(orgId)}/${loanId}/check-off/${action}`, JSON.stringify(body)),

  async openForm(orgId: number, loanId: number) {
    const tab = window.open("", "_blank"); // opened before the await so it is not blocked
    const res = await fetch(`${base(orgId)}/${loanId}/check-off/form`, { credentials: "include", headers: authHeader() });
    if (!res.ok || !tab) {
      tab?.close();
      return false;
    }
    tab.location.href = URL.createObjectURL(await res.blob());
    return true;
  },
};
