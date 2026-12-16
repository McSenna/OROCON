import AsyncStorage from '@react-native-async-storage/async-storage';
import { createProtectedCache } from '@/src/utils/protectedCache';

export const protectedCache = createProtectedCache(AsyncStorage);
