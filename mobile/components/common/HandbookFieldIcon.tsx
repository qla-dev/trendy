import {
  Accessibility, Activity, Baby, Biohazard, Bone, Brain, BriefcaseMedical, Bug,
  Dna, Droplets, Dumbbell, Ear, Eye, Filter, FlaskConical, Flower2,
  Hand, HandHeart, Heart, HeartPulse, Hourglass, House, MessagesSquare, Microscope,
  PersonStanding, Pill, Ribbon, ScanFace, ScanLine, Scissors, ShieldCheck, ShieldPlus,
  Siren, Stethoscope, Syringe, TestTube, Utensils, Venus, Waves, Wind,
} from 'lucide-react-native';

const icons = {
  Accessibility, Activity, Baby, Biohazard, Bone, Brain, BriefcaseMedical, Bug,
  Dna, Droplets, Dumbbell, Ear, Eye, Filter, FlaskConical, Flower2,
  Hand, HandHeart, Heart, HeartPulse, Hourglass, House, MessagesSquare, Microscope,
  PersonStanding, Pill, Ribbon, ScanFace, ScanLine, Scissors, ShieldCheck, ShieldPlus,
  Siren, Stethoscope, Syringe, TestTube, Utensils, Venus, Waves, Wind,
};

export function HandbookFieldIcon({ icon, size, color }: { icon?: string | null; size: number; color: string }) {
  const Icon = icon && Object.hasOwn(icons, icon) ? icons[icon as keyof typeof icons] : Stethoscope;
  return <Icon size={size} color={color} />;
}
