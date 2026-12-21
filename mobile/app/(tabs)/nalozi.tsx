import { DataListScreen } from '@/components/common/DataListScreen';
import { Enalog } from '@/services/enalog';

export default function NaloziScreen() {
  return (
    <DataListScreen
      queryKey="work-orders"
      title="Nalozi"
      subtitle="Radni nalozi (RN) iz Pantheona"
      load={signal => Enalog.workOrders(signal)}
    />
  );
}
