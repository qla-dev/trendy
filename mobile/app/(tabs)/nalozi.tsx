import { DataListScreen } from '@/components/common/DataListScreen';
import { Enalog } from '@/services/enalog';

export default function NaloziScreen() {
  return (
    <DataListScreen
      queryKey="mobile-work-orders"
      title="Nalozi"
      kind="workOrders"
      load={Enalog.workOrders}
    />
  );
}
