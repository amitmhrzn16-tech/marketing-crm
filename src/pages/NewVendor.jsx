import { useEffect, useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { Loading, Page, Panel } from "../components/ui.jsx";
import VendorForm from "../components/vendors/VendorForm.jsx";

export default function NewVendor() {
  const { user } = useAuth();
  const nav = useNavigate();
  const leadId = useSearchParams()[0].get("lead");
  const [setup, setSetup] = useState(null);
  const [start, setStart] = useState(leadId ? null : {});

  useEffect(() => { api.get("/vendors/setup").then(setSetup).catch(() => setSetup({ on: false })); }, []);
  useEffect(() => {
    if (!leadId) return;
    api.get(`/leads/${leadId}`).then(({ lead }) => setStart({ name: lead.name, mobile: lead.phone, email: lead.email, city: lead.city, address: lead.location_label, business_type: lead.scrape_keyword }))
      .catch(() => setStart({}));
  }, [leadId]);

  async function save(v) {
    const made = await api.post("/vendors", { ...v, lead_id: leadId ? Number(leadId) : null });
    nav(`/${user.role}/vendors?open=${made.id}`);
  }

  const on = setup?.on;
  return (
    <Page title="New vendor" about={!setup ? "" : on ? "Typed here once. Accounting and the DMS get it after an admin approves." : "Saved here, and in accounting when that is connected."}>
      <Panel className="max-w-3xl">
        {setup && start ? <VendorForm start={start} setup={setup} saveWords={on ? "Send for approval" : "Save"} onSave={save} onCancel={() => nav(-1)} /> : <Loading />}
      </Panel>
    </Page>
  );
}
