import {
  Activity, Brain, Compass, Droplets, Flame, HeartPulse, Moon, ShieldAlert, Thermometer, Wind,
} from 'lucide-react-native';

const icons: Record<string, typeof Activity> = {
  Activity, Brain, Compass, Droplets, Flame, HeartPulse, Moon, ShieldAlert, Thermometer, Wind,
};

export function TriageScenarioIcon({ name, size, color }: { name: string; size: number; color: string }) {
  const Icon = icons[name] ?? Activity;
  return <Icon size={size} color={color} />;
}
