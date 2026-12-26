import { useEffect, useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { Loading, Page, Panel } from "../components/ui.jsx";
import KycForm from "../components/vendors/KycForm.jsx";
import VendorForm from "../components/vendors/VendorForm.jsx";

export default function NewVendor() {
  const { user } = useAuth();
  const nav = useNavigate();
  const leadId = useSearchParams()[0].get("lead");
  const [setup, setSetup] = useState(null);
  const [made, setMade] = useState(null);
  const [start, setStart] = useState(leadId ? null : {});

  useEffect(() => { api.get("/vendors/setup").then(setSetup).catch(() => setSetup({ on: false })); }, []);
  useEffect(() => {
    if (!leadId) return;
    api.get(`/leads/${leadId}`).then(({ lead }) => setStart({ name: lead.name, mobile: lead.phone, email: lead.email, city: lead.city, address: lead.location_label, business_type: lead.scrape_keyword }))
      .catch(() => setStart({}));
  }, [leadId]);

  const on = setup?.on;
  async function save(v) {
    const made = await api.post("/vendors", { ...v, lead_id: leadId ? Number(leadId) : null });
    setMade(made);
  }
  const done = () => nav(`/${user.role}/vendors?open=${made.id}`);

  if (made) {
    return (
      <Page title={`KYC for ${made.name}`} about={`${on ? "The vendor waits for approval. " : ""}Add its KYC now, or within seven days.`}>
        <Panel className="max-w-3xl"><KycForm vendor={made} laterWords="Add it later" onSaved={done} onLater={done} /></Panel>
      </Page>
    );
  }

  return (
    <Page about={!setup ? "" : on ? "Accounting and the DMS get it after an admin approves." : "Saved here, and in accounting when that is connected."}>
      <Panel className="max-w-3xl">
        {setup && start ? <VendorForm start={start} setup={setup} saveWords={on ? "Send for approval" : "Save"} onSave={save} onCancel={() => nav(-1)} /> : <Loading />}
      </Panel>
    </Page>
  );
}
