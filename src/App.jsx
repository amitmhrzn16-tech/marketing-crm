import { useEffect, useState } from "react";
import { Navigate, Route, Routes, useLocation } from "react-router-dom";
import { LazyMotion, MotionConfig, domMax } from "motion/react";
import * as m from "motion/react-m";
import { AuthProvider, useAuth } from "./context/AuthContext.jsx";
import Sidebar, { BottomBar, Tabs } from "./components/Sidebar.jsx";
import { api } from "./lib/api.js";
import Band from "./components/Band.jsx";
import { arrive } from "./lib/motion.js";
import { menuFor, placeOf } from "./lib/menu.js";

import Login            from "./pages/Login.jsx";
import AdminDashboard   from "./pages/AdminDashboard.jsx";
import CreatorDashboard from "./pages/CreatorDashboard.jsx";
import LeadDetailPage   from "./pages/LeadDetailPage.jsx";
import CreatorTodos     from "./pages/CreatorTodos.jsx";
import UsersAdmin       from "./pages/UsersAdmin.jsx";
import Pipeline         from "./pages/Pipeline.jsx";
import SettingsPage     from "./pages/SettingsPage.jsx";
import MessagesPage     from "./pages/MessagesPage.jsx";
import WhatsAppChat     from "./pages/WhatsAppChat.jsx";
import Clients          from "./pages/Clients.jsx";
import ClientDetail     from "./pages/ClientDetail.jsx";
import EmailDesigner    from "./pages/EmailDesigner.jsx";
import Reports          from "./pages/Reports.jsx";
import OmniInbox        from "./pages/OmniInbox.jsx";
import LiveMap          from "./pages/LiveMap.jsx";
import FieldStaffReports from "./pages/FieldStaffReports.jsx";
import FieldStaffDetail  from "./pages/FieldStaffDetail.jsx";
import FieldClientReports from "./pages/FieldClientReports.jsx";
import FieldWork         from "./pages/FieldWork.jsx";
import Expenses         from "./pages/Expenses.jsx";
import Today            from "./pages/Today.jsx";
import Vendors          from "./pages/Vendors.jsx";
import VendorCare       from "./pages/VendorCare.jsx";
import VendorActivity   from "./pages/VendorActivity.jsx";
import VendorList from "./pages/VendorList.jsx";
import FollowUps   from "./pages/FollowUps.jsx";
import Rebates          from "./pages/Rebates.jsx";
import NewVendor        from "./pages/NewVendor.jsx";
import Growth           from "./pages/Growth.jsx";
import Connections      from "./pages/Connections.jsx";
import Ads              from "./pages/Ads.jsx";
import Videos           from "./pages/Videos.jsx";
import Studio           from "./pages/Studio.jsx";
import AdminContent     from "./pages/AdminContent.jsx";
import CreatorContent   from "./pages/CreatorContent.jsx";

import AutomationBuilder from "./components/AutomationBuilder.jsx";
import ContentCalendar   from "./components/ContentCalendar.jsx";
import LeadList          from "./components/LeadList.jsx";
import LeadSearch        from "./pages/LeadSearch.jsx";
import LeadAgent         from "./pages/LeadAgent.jsx";
import ShopScores        from "./pages/ShopScores.jsx";
import MediaVault        from "./components/MediaVault.jsx";
import TargetsEditor     from "./components/TargetsEditor.jsx";
import RetentionReport   from "./components/RetentionReport.jsx";

export default function App() {
  return (
    <AuthProvider>
      <LazyMotion features={domMax} strict>
        <MotionConfig reducedMotion="user">
          <Routes>
            <Route path="/login" element={<Login />} />
            <Route path="/*"     element={<Protected><Shell /></Protected>} />
          </Routes>
        </MotionConfig>
      </LazyMotion>
    </AuthProvider>
  );
}

function Protected({ children }) {
  const { user, loading } = useAuth();
  if (loading) {
    return (
      <div className="grid h-full place-items-center text-slate-500 dark:text-slate-500">
        Loading…
      </div>
    );
  }
  if (!user) return <Navigate to="/login" replace />;
  return children;
}

function Shell() {
  const { user } = useAuth();
  const [navOpen, setNavOpen] = useState(false);
  const { pathname } = useLocation();

  // Close the mobile drawer whenever the route changes.
  useEffect(() => { setNavOpen(false); }, [pathname]);

  // How many vendors need somebody, for the number beside Vendors.
  const [waiting, setWaiting] = useState(0);
  const sells = user.role !== "content_creator";
  useEffect(() => {
    if (!sells) return;
    api.get("/vendors/path").then((p) => setWaiting(p.needs)).catch(() => {});
  }, [pathname, sells, user.role]);

  return (
    <div className="flex h-full bg-white text-slate-900 dark:bg-slate-950 dark:text-slate-100">
      <Sidebar open={navOpen} onClose={() => setNavOpen(false)} waiting={waiting} />
      <div className="flex min-w-0 flex-1 flex-col">
        <Band />
        <Tabs />
        <main className="min-h-0 flex-1 overflow-y-auto">
          <m.div key={placeOf(menuFor(user), pathname)?.tab.to ?? pathname} {...arrive} className="h-full">
          <Routes>
            <Route path="/" element={<Navigate to={`/${user.role}`} replace />} />

            {/* Admin */}
            <Route path="/admin"             element={<Role allow="admin"><Today /></Role>} />
            <Route path="/admin/overview"    element={<Role allow="admin"><AdminDashboard /></Role>} />
            <Route path="/admin/growth"      element={<Role allow="admin"><Growth /></Role>} />
            <Route path="/admin/connections" element={<Role allow="admin"><Connections /></Role>} />
            <Route path="/admin/ads"         element={<Role allow="admin"><Ads /></Role>} />
            <Route path="/admin/studio"      element={<Role allow="admin"><Studio /></Role>} />
            <Route path="/admin/videos"      element={<Role allow="admin"><Videos /></Role>} />
            <Route path="/admin/vendors"     element={<Role allow="admin"><Vendors /></Role>} />
            <Route path="/admin/lead-search" element={<Role allow="admin"><LeadSearch /></Role>} />
            <Route path="/admin/lead-agent"  element={<Role allow="admin"><LeadAgent /></Role>} />
            <Route path="/admin/shop-scores" element={<Role allow="admin"><ShopScores /></Role>} />
            <Route path="/admin/vendor-care" element={<Role allow="admin"><VendorCare /></Role>} />
            <Route path="/admin/vendor-activity" element={<Role allow="admin"><VendorActivity /></Role>} />
            <Route path="/admin/vendor-list" element={<Role allow="admin"><VendorList /></Role>} />
            <Route path="/admin/follow-ups" element={<Role allow="admin"><FollowUps /></Role>} />
            <Route path="/admin/rebates" element={<Role allow="admin"><Rebates /></Role>} />
            <Route path="/admin/vendors/new" element={<Role allow="admin"><NewVendor /></Role>} />
            <Route path="/admin/targets"     element={<Role allow="admin"><TargetsEditor /></Role>} />
            <Route path="/admin/retention"   element={<Role allow="admin"><RetentionReport /></Role>} />
            <Route path="/admin/automations" element={<Role allow="admin"><AutomationBuilder /></Role>} />
            <Route path="/admin/leads"       element={<Role allow="admin"><LeadList /></Role>} />
            <Route path="/admin/leads/:id"   element={<Role allow="admin"><LeadDetailPage /></Role>} />
            <Route path="/admin/users"       element={<Role allow="admin"><UsersAdmin /></Role>} />
            <Route path="/admin/pipeline"    element={<Role allow="admin"><Pipeline /></Role>} />
            <Route path="/admin/messages"    element={<Role allow="admin"><MessagesPage /></Role>} />
            <Route path="/admin/whatsapp"    element={<Role allow="admin"><WhatsAppChat /></Role>} />
            <Route path="/admin/clients"     element={<Role allow="admin"><Clients /></Role>} />
            <Route path="/admin/clients/:id" element={<Role allow="admin"><ClientDetail /></Role>} />
            <Route path="/admin/email-designer" element={<Role allow="admin"><EmailDesigner /></Role>} />
            <Route path="/admin/reports"     element={<Role allow="admin"><Reports /></Role>} />
            <Route path="/admin/map"                    element={<Role allow="admin"><LiveMap /></Role>} />
            <Route path="/admin/field-reports"          element={<Role allow="admin"><FieldStaffReports /></Role>} />
            <Route path="/admin/field-reports/staff/:id" element={<Role allow="admin"><FieldStaffDetail /></Role>} />
            <Route path="/admin/client-reports"         element={<Role allow="admin"><FieldClientReports /></Role>} />
            <Route path="/admin/field"                  element={<Role allow="admin"><FieldWork /></Role>} />
            <Route path="/admin/inbox"       element={<Role allow="admin"><OmniInbox /></Role>} />
            <Route path="/sales_marketing/inbox" element={<Role allow="sales_marketing"><OmniInbox /></Role>} />
            <Route path="/admin/expenses"            element={<Role allow="admin"><Expenses /></Role>} />
            <Route path="/admin/content"             element={<Role allow="admin"><AdminContent /></Role>} />
            <Route path="/admin/calendar"            element={<Role allow="admin"><ContentCalendar /></Role>} />
            <Route path="/sales_marketing/expenses"  element={<Role allow="sales_marketing"><Expenses /></Role>} />
            <Route path="/content_creator/expenses"  element={<Role allow="content_creator"><Expenses /></Role>} />
            <Route path="/admin/settings"    element={<Role allow="admin"><SettingsPage /></Role>} />

            {/* Sales / Marketing */}
            <Route path="/sales_marketing"             element={<Role allow="sales_marketing"><Today /></Role>} />
            <Route path="/sales_marketing/vendors"     element={<Role allow="sales_marketing"><Vendors /></Role>} />
            <Route path="/sales_marketing/vendor-care" element={<Role allow="sales_marketing"><VendorCare /></Role>} />
            <Route path="/sales_marketing/vendor-activity" element={<Role allow="sales_marketing"><VendorActivity /></Role>} />
            <Route path="/sales_marketing/follow-ups" element={<Role allow="sales_marketing"><FollowUps /></Role>} />
            <Route path="/sales_marketing/vendors/new" element={<Role allow="sales_marketing"><NewVendor /></Role>} />
            <Route path="/sales_marketing/leads"       element={<Role allow="sales_marketing"><LeadList /></Role>} />
            <Route path="/sales_marketing/leads/:id"   element={<Role allow="sales_marketing"><LeadDetailPage /></Role>} />
            <Route path="/sales_marketing/scraper"     element={<Role allow="sales_marketing"><LeadSearch /></Role>} />
            <Route path="/sales_marketing/shop-scores" element={<Role allow="sales_marketing"><ShopScores /></Role>} />
            <Route path="/sales_marketing/automations" element={<Role allow="sales_marketing"><AutomationBuilder /></Role>} />
            <Route path="/sales_marketing/pipeline"    element={<Role allow="sales_marketing"><Pipeline /></Role>} />
            <Route path="/sales_marketing/messages"    element={<Role allow="sales_marketing"><MessagesPage /></Role>} />
            <Route path="/sales_marketing/whatsapp"    element={<Role allow="sales_marketing"><WhatsAppChat /></Role>} />
            <Route path="/sales_marketing/clients"     element={<Role allow="sales_marketing"><Clients /></Role>} />
            <Route path="/sales_marketing/clients/:id" element={<Role allow="sales_marketing"><ClientDetail /></Role>} />
            <Route path="/sales_marketing/field"       element={<Role allow="sales_marketing"><FieldWork /></Role>} />
            <Route path="/sales_marketing/settings"    element={<Role allow="sales_marketing"><SettingsPage /></Role>} />

            {/* Creator */}
            <Route path="/content_creator"          element={<Role allow="content_creator"><CreatorDashboard /></Role>} />
            <Route path="/content_creator/content"  element={<Role allow="content_creator"><CreatorContent /></Role>} />
            <Route path="/content_creator/calendar" element={<Role allow="content_creator"><ContentCalendar /></Role>} />
            <Route path="/content_creator/studio"   element={<Role allow="content_creator"><Studio /></Role>} />
            <Route path="/content_creator/videos"   element={<Role allow="content_creator"><Videos /></Role>} />
            <Route path="/content_creator/todos"    element={<Role allow="content_creator"><CreatorTodos /></Role>} />
            <Route path="/content_creator/media"    element={<Role allow="content_creator"><MediaVault /></Role>} />
            <Route path="/content_creator/settings" element={<Role allow="content_creator"><SettingsPage /></Role>} />

            <Route path="*" element={<NotFound />} />
          </Routes>
          </m.div>
        </main>
        <BottomBar onMore={() => setNavOpen(true)} waiting={waiting} />
      </div>
    </div>
  );
}

function Role({ allow, children }) {
  const { user } = useAuth();
  if (user.role === "admin" || user.role === allow) return children;
  return <div className="p-6 text-rose-600 dark:text-rose-400">Forbidden for your role.</div>;
}

function NotFound() {
  return <div className="p-10 text-slate-500 dark:text-slate-500">Page not found.</div>;
}
