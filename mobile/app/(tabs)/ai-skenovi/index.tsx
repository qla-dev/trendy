import { DataListScreen } from '@/components/common/DataListScreen';
import { Enalog } from '@/services/enalog';

export default function AiSkenoviScreen() {
  return (
    <DataListScreen
      queryKey="mobile-ai-scans"
      title="AI skenovi"
      kind="scans"
      load={Enalog.aiScans}
    />
  );
}
