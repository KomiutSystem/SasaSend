/**
 * Curated Unsplash imagery for the SasaSend marketing site.
 * Sized + cropped via Unsplash's on-the-fly params for fast, responsive loads.
 */
const u = (id: string, w = 1400, ratio = "") =>
  `https://images.unsplash.com/photo-${id}?auto=format&fit=crop&q=70&w=${w}${ratio}`;

export const IMAGES = {
  heroRider: u("1768423083233-b3f696c9b703", 2200),
  bodaRider: u("1551356522-050fbef473bf"),
  nairobiStreet: u("1709820300614-28c47eedcd39"),
  courier: u("1566576721346-d4a3b4eaeb55"),
  marketSeller: u("1687422809617-a7d97879b3b0"),
  parcels: u("1617347454431-f49d7ff5c3b1"),
  cityRider: u("1667844141292-0754524d5897"),
};
