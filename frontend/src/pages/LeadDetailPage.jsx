import { useParams } from "react-router-dom";
import LeadProfile from "../components/LeadProfile.jsx";

export default function LeadDetailPage() {
  const { id } = useParams();
  return <LeadProfile leadId={id} />;
}
