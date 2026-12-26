import { useEffect, useState } from "react";
import { api } from "../lib/api";
import CareSwitches from "../components/CareSwitches.jsx";
import ClaudeSetup from "../components/ClaudeSetup.jsx";
import SystemSetup from "../components/SystemSetup.jsx";
import { MODES } from "../lib/vendors.js";
import { Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

export default function Connections() {
  const [c, setC] = useState(null);
  const [trouble, setTrouble] = useState("");
  useEffect(() => { api.get("/admin/connections").then(setC).catch((e) => setTrouble(wordsOf(e))); }, []);

  if (!c) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const nv = c.new_vendors;
  const [tone, word, line] = !nv.connected ? ["none", "Not connected", "New clients go to accounting's vendor list without approval, and not to the DMS."]
    : nv.problem ? ["bad", "No answer", nv.problem] : nv.on ? MODES[nv.mode] : ["none", "Off", "It is switched off in accounting, so new clients stay as they always did and nothing goes to the DMS."];

  return (
    <Page about="Where a vendor goes from here, and what sends things in.">
      <Panel title="New vendors to accounting and the DMS">
        <div className="space-y-2 p-5">
          <State tone={tone}>{word}</State>
          <p>{line}</p>
          {nv.on && !nv.problem && nv.cities.length === 0 && <p className={noteCls("warn")}>The DMS's cities and branches haven't been read yet. Accounting reads them once it is on Practice or Live.</p>}
          {nv.connected && <p className="soft text-sm">Off, Practice and Live are switched in accounting, on its page New Vendors.</p>}
        </div>
      </Panel>
      <CareSwitches />
      <ClaudeSetup />
      <Panel title="Set up a connection">
        {c.systems.map((x) => <SystemSetup key={x.name} s={x} onChanged={(next) => setC((all) => ({ ...all, systems: all.systems.map((y) => (y.name === next.name ? next : y)) }))} />)}
      </Panel>
      <Panel title="Set up elsewhere">
        {c.others.map((o) => (
          <div key={o.name} className="panel-row flex-wrap sm:flex-nowrap">
            <div className="min-w-0 flex-1 basis-full sm:basis-0"><span className="block font-semibold">{o.name}</span><span className="soft text-sm">{o.what}</span></div>
            <State tone={o.set ? "ok" : "none"}>{o.set ? "Ready" : "No key yet"}</State>
          </div>
        ))}
      </Panel>
    </Page>
  );
}
