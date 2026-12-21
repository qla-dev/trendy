import { DataListScreen } from '@/components/common/DataListScreen';
import { Enalog } from '@/services/enalog';

export default function AiSkenoviScreen() {
  return (
    <DataListScreen
      queryKey="ai-scans"
      title="AI skenovi"
      subtitle="AI skeniranje narudžbi"
      load={signal => Enalog.aiScans(signal)}
    />
  );
}
