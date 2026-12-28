import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useIsMobile } from '@/hooks/use-mobile';
import type { Tree } from '@/types';
import { Icon, LatLng, Map as LeafletMap } from 'leaflet';
import { Locate, MapPin, Search, User, Calendar, Ruler, Trees, Info, MapPin as PinIcon, FileText, CheckCircle2, Clock } from 'lucide-react';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { MapContainer, Marker, Popup, TileLayer, useMapEvents } from 'react-leaflet';

import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

import { Link } from '@inertiajs/react';
import treeMarker from '../../img/tree_marker.svg';
import treeMarkerUnverified from '../../img/tree_marker_unverified.svg';
import MapResizer from '@/components/map-resizer';

interface MapPickerProps {
    value?: { lat: number; lng: number };
    onChange?: (location: { lat: number; lng: number; accuracy: number | null }) => void;
    className?: string;
    trees?: Tree[];
    isQaMode?: boolean;
}

// Custom marker icon for location selection
const locationIcon = new Icon({
    iconUrl: markerIcon,
    iconRetinaUrl: markerIcon2x,
    shadowUrl: markerShadow,
    iconSize: [25, 41],
    iconAnchor: [12, 41],
    popupAnchor: [1, -34],
    shadowSize: [41, 41],
});

// Custom marker icon for verified trees (green)
const treeIcon = new Icon({
    iconUrl: treeMarker,
    iconRetinaUrl: treeMarker,
    iconSize: [40, 40],
    iconAnchor: [20, 40],
    popupAnchor: [0, -40],
});

// Custom marker icon for unverified trees (amber)
const unverifiedTreeIcon = new Icon({
    iconUrl: treeMarkerUnverified,
    iconRetinaUrl: treeMarkerUnverified,
    iconSize: [36, 36],
    iconAnchor: [18, 36],
    popupAnchor: [0, -36],
});

// Component to handle map events
function MapEvents({ onLocationSelect }: { onLocationSelect: (latlng: LatLng) => void }) {
    useMapEvents({
        click(e) {
            onLocationSelect(e.latlng);
        },
    });
    return null;
}

export default function TreeMap({ value, onChange, className = '', trees = [], isQaMode = false }: MapPickerProps) {
    // Check if we're on a mobile device
    const isMobile = useIsMobile();

    // Default location (can be customized)
    const defaultLocation = { lat: 50.554233, lng: 9.677045 };

    // State for the selected location and accuracy
    const [location, setLocation] = useState<{ lat: number; lng: number }>(value || defaultLocation);
    const [accuracy, setAccuracy] = useState<number | null>(null);

    // State for the address input
    const [address, setAddress] = useState<string>('');
    const [suggestions, setSuggestions] = useState<Array<{ display_name: string; lat: string; lon: string }>>([]);
    const [showSuggestions, setShowSuggestions] = useState<boolean>(false);
    const [isInputFocused, setIsInputFocused] = useState<boolean>(false);

    // State for loading indicators
    const [isSearching, setIsSearching] = useState<boolean>(false);
    const [isLocating, setIsLocating] = useState<boolean>(false);

    // State for keyboard navigation
    const [selectedSuggestionIndex, setSelectedSuggestionIndex] = useState<number>(-1);

    // Debounce timer reference
    const debounceTimerRef = useRef<NodeJS.Timeout | null>(null);

    // Reference to the map instance
    const mapRef = useRef<LeafletMap | null>(null);

    // Reference to the search input
    const searchInputRef = useRef<HTMLInputElement>(null);

    // Reference to the suggestions container
    const suggestionsRef = useRef<HTMLDivElement>(null);

    // Initialize the component with the default location and address
    useEffect(() => {
        // Initialize with the provided value or default location
        const initialLocation = value || defaultLocation;
        setLocation(initialLocation);

        // Get the address for the initial location
        void reverseGeocode(initialLocation.lat, initialLocation.lng);

        // Update the parent component with the initial location
        // onChange?.({ ...initialLocation, accuracy: null });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // Handle click outside to close suggestions
    useEffect(() => {
        const handleClickOutside = (event: MouseEvent) => {
            if (
                suggestionsRef.current &&
                !suggestionsRef.current.contains(event.target as Node) &&
                searchInputRef.current &&
                !searchInputRef.current.contains(event.target as Node)
            ) {
                setShowSuggestions(false);
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
        };
    }, []);

    // Handle keyboard navigation for suggestions
    const handleKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (!showSuggestions || suggestions.length === 0) return;

        // Close suggestions on Escape
        if (e.key === 'Escape') {
            setShowSuggestions(false);
            setSelectedSuggestionIndex(-1);
            return;
        }

        // Handle arrow down to navigate to the next suggestion
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setSelectedSuggestionIndex((prev) => (prev < suggestions.length - 1 ? prev + 1 : prev));
            return;
        }

        // Handle arrow up to navigate to the previous suggestion
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            setSelectedSuggestionIndex((prev) => (prev > 0 ? prev - 1 : prev));
            return;
        }

        // Handle Enter key to select the currently selected suggestion or the first one if none selected
        if (e.key === 'Enter' && suggestions.length > 0) {
            e.preventDefault();
            const indexToSelect = selectedSuggestionIndex >= 0 ? selectedSuggestionIndex : -1;
            if (indexToSelect < 0) {
                handleSubmit(e);
                return;
            }
            handleSuggestionSelect(suggestions[indexToSelect]);
            return;
        }
    };

    // Update the location when the value prop changes
    useEffect(() => {
        if (value) {
            setLocation(value);
            void reverseGeocode(value.lat, value.lng);
        }
    }, [value]);

    // Handle location selection from the map
    const handleLocationSelect = useCallback(
        (latlng: LatLng) => {
            const newLocation = { lat: latlng.lat, lng: latlng.lng };
            setLocation(newLocation);
            setAccuracy(null); // Reset accuracy when manually selecting location
            setAddress(`${newLocation.lat.toFixed(6)}, ${newLocation.lng.toFixed(6)}`);
            void reverseGeocode(latlng.lat, latlng.lng);
            onChange?.({ ...newLocation, accuracy: null });
        },
        [onChange],
    );

    // Geocode an address to coordinates
    const geocodeAddress = async () => {
        if (!address.trim()) return;

        setIsSearching(true);
        try {
            const response = await fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(address)}`, {
                signal: AbortSignal.timeout(5000),
            });
            const data = await response.json();

            if (data && data.length > 0) {
                const { lat, lon } = data[0];
                const newLocation = { lat: parseFloat(lat), lng: parseFloat(lon) };
                setLocation(newLocation);
                setAccuracy(null); // Reset accuracy when searching for an address
                onChange?.({ ...newLocation, accuracy: null });

                // Center the map on the new location
                mapRef.current?.setView([newLocation.lat, newLocation.lng], 17);
            }
        } catch (error) {
            console.error('Error geocoding address:', error);
        } finally {
            setIsSearching(false);
        }
    };

    // Reverse geocode coordinates to an address
    const reverseGeocode = async (lat: number, lng: number) => {
        try {
            const response = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}`, {
                signal: AbortSignal.timeout(5000),
            });
            const data = await response.json();

            if (data && data.display_name) {
                setAddress(data.display_name);
            } else {
                setAddress(`${lat.toFixed(6)}, ${lng.toFixed(6)}`);
            }
        } catch (error) {
            console.error('Error reverse geocoding:', error);
            setAddress(`${lat.toFixed(6)}, ${lng.toFixed(6)}`);
        }
    };

    // Get the user's current location
    const getCurrentLocation = async () => {
        setIsLocating(true);

        if (navigator.geolocation) {
            // Add timeout option (10 seconds)
            const options = {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 0,
            };

            navigator.geolocation.getCurrentPosition(
                async (position) => {
                    const { latitude, longitude, accuracy: positionAccuracy } = position.coords;
                    const newLocation = { lat: latitude, lng: longitude };
                    setLocation(newLocation);
                    setAccuracy(positionAccuracy);

                    onChange?.({ ...newLocation, accuracy: positionAccuracy });

                    // Center the map on the user's location
                    mapRef.current?.setView([latitude, longitude], 17);

                    setAddress(`${latitude.toFixed(6)}, ${longitude.toFixed(6)}`);

                    try {
                        // Perform reverse geocoding and wait for it to complete
                        const response = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${latitude}&lon=${longitude}`, {
                            signal: AbortSignal.timeout(5000),
                        });
                        const data = await response.json();

                        if (data && data.display_name) {
                            setAddress(data.display_name);
                        } else {
                            setAddress(`${latitude.toFixed(6)}, ${longitude.toFixed(6)}`);
                        }
                    } catch (error) {
                        console.error('Error reverse geocoding:', error);
                        setAddress(`${latitude.toFixed(6)}, ${longitude.toFixed(6)}`);
                    }

                    setIsLocating(false);
                },
                (error) => {
                    console.error('Error getting current location:', error);
                    setIsLocating(false);
                },
                options,
            );
        } else {
            console.error('Geolocation is not supported by this browser.');
            setIsLocating(false);
        }
    };

    // Fetch address suggestions as the user types
    const fetchSuggestions = async (query: string) => {
        if (!query.trim() || query.length < 3) {
            setSuggestions([]);
            setShowSuggestions(false);
            setSelectedSuggestionIndex(-1);
            return;
        }

        try {
            const response = await fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(query)}&limit=5`, {
                signal: AbortSignal.timeout(5000),
            });
            const data = await response.json();

            if (data && data.length > 0) {
                setSuggestions(data);
                setShowSuggestions(true);
                setSelectedSuggestionIndex(-1); // Reset selection when suggestions change
            } else {
                setSuggestions([]);
                setShowSuggestions(false);
                setSelectedSuggestionIndex(-1);
            }
        } catch (error) {
            console.error('Error fetching suggestions:', error);
            setSuggestions([]);
            setShowSuggestions(false);
            setSelectedSuggestionIndex(-1);
        }
    };

    // Handle address input change with debounce
    const handleAddressChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const value = e.target.value;
        setAddress(value);

        // Clear any existing timer
        if (debounceTimerRef.current) {
            clearTimeout(debounceTimerRef.current);
        }

        // Set a new timer to fetch suggestions after 300 ms
        debounceTimerRef.current = setTimeout(() => {
            void fetchSuggestions(value);
        }, 300);
    };

    // Handle suggestion selection
    const handleSuggestionSelect = (suggestion: { display_name: string; lat: string; lon: string }) => {
        setAddress(suggestion.display_name);
        const newLocation = { lat: parseFloat(suggestion.lat), lng: parseFloat(suggestion.lon) };
        setLocation(newLocation);
        setAccuracy(null);
        onChange?.({ ...newLocation, accuracy: null });

        // Center the map on the new location
        mapRef.current?.setView([newLocation.lat, newLocation.lng], 17);

        // Hide suggestions and reset selection
        setShowSuggestions(false);
        setSelectedSuggestionIndex(-1);
    };

    // Handle form submission
    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        void geocodeAddress();
        setShowSuggestions(false);
        setSelectedSuggestionIndex(-1);
    };

    // Handle input blur
    const handleInputBlur = () => {
        setIsInputFocused(false);
    };

    // Handle input click to move cursor to the end of text
    // Only do this on mobile and when the input wasn't previously focused
    const handleInputClick = () => {
        if (isMobile && !isInputFocused && searchInputRef.current) {
            const length = searchInputRef.current.value.length;
            searchInputRef.current.setSelectionRange(length, length);
        }
        setIsInputFocused(true);
    };

    return (
        <div className={`flex h-full flex-col ${className}`}>
            {/* Search bar */}
            <form onSubmit={handleSubmit} className="mb-4 flex flex-wrap gap-2">
                <div className="relative min-w-[200px] flex-grow">
                    <Input
                        ref={searchInputRef}
                        type="text"
                        placeholder="Search for an address"
                        value={address}
                        onChange={handleAddressChange}
                        onKeyDown={handleKeyDown}
                        onClick={handleInputClick}
                        onBlur={handleInputBlur}
                        className="pr-10"
                    />
                    <div className="absolute inset-y-0 right-0 flex items-center pr-3">
                        <Search className="h-4 w-4 text-muted-foreground" />
                    </div>

                    {/* Suggestions dropdown */}
                    {showSuggestions && suggestions.length > 0 && (
                        <div ref={suggestionsRef} className="absolute z-[9999] mt-1 w-full rounded-md border border-gray-200 bg-popover shadow-lg">
                            <ul className="max-h-60 overflow-auto py-1 text-base">
                                {suggestions.map((suggestion, index) => (
                                    <li
                                        key={index}
                                        className={`relative flex cursor-pointer items-center px-3 py-2 select-none hover:bg-accent hover:text-accent-foreground ${
                                            index === selectedSuggestionIndex ? 'bg-accent text-accent-foreground' : ''
                                        }`}
                                        onClick={() => handleSuggestionSelect(suggestion)}
                                    >
                                        <MapPin className="mr-2 h-4 w-4 text-muted-foreground" />
                                        <span className="truncate text-sm">{suggestion.display_name}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
                <Button type="submit" disabled={isSearching} className="whitespace-nowrap">
                    {isSearching ? 'Searching...' : 'Search'}
                </Button>
                <Button type="button" variant="outline" onClick={getCurrentLocation} disabled={isLocating} className="whitespace-nowrap">
                    <Locate className="mr-2 h-4 w-4" />
                    {isLocating ? 'Locating...' : 'My Location'}
                </Button>
            </form>

            {/* Map container */}
            <div className="min-h-[300px] w-full flex-1 rounded-md border">
                <MapContainer center={[location.lat, location.lng]} zoom={13} style={{ height: '100%', width: '100%', zIndex: 10 }} ref={mapRef}>
                    {/* ESRI World Imagery Tile Layer */}
                    <TileLayer
                        url="https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}"
                        attribution="Tiles &copy; <a href='https://www.esri.com/'>Esri</a> &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community"
                        maxZoom={20}
                    />

                    {/* OpenStreetMap overlay for streets only */}
                    <TileLayer
                        url="https://{s}.basemaps.cartocdn.com/light_only_labels/{z}/{x}/{y}{r}.png"
                        attribution="&copy; <a href='https://www.openstreetmap.org/copyright'>OpenStreetMap</a> contributors &copy; <a href='https://carto.com/attributions'>CARTO</a>"
                        maxZoom={20}
                    />

                    {/* Marker for the selected location (only shown once user picks/searches a location) */}
                    {value && <Marker position={[location.lat, location.lng]} icon={locationIcon} />}

                    {/* Markers for all trees (RFC 7946 GeoJSON: coordinates = [lng, lat]) */}
                    {trees.map((tree) => {
                        const lng = tree.location.coordinates[0];
                        const lat = tree.location.coordinates[1];
                        const approvedCount = tree.approved_measurements_count ?? 0;
                        const pendingCount = tree.pending_measurements_count ?? 0;
                        const rejectedCount = tree.rejected_measurements_count ?? 0;
                        const ownPendingCount = tree.own_pending_measurements_count ?? 0;
                        const isVerified = approvedCount > 0;

                        return (
                            <Marker
                                key={tree.id}
                                position={[lat, lng]}
                                icon={isVerified ? treeIcon : unverifiedTreeIcon}
                                opacity={isVerified ? 1 : 0.85}
                            >
                                <Popup className="tree-popup">
                                    <div className={`${isMobile ? 'max-w-[280px]' : 'max-w-[350px]'} overflow-y-auto overflow-x-hidden`}>
                                        <div
                                            className={`mb-3 rounded-md p-2 ${
                                                isVerified ? 'bg-emerald-50 border border-emerald-200' : 'bg-amber-50 border border-amber-200'
                                            }`}
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center">
                                                    <Trees
                                                        className={`mr-1.5 h-4 w-4 shrink-0 ${
                                                            isVerified ? 'text-emerald-700' : 'text-amber-700'
                                                        }`}
                                                    />
                                                    <h3
                                                        className={`text-base font-bold ${
                                                            isVerified ? 'text-emerald-900' : 'text-amber-900'
                                                        }`}
                                                    >
                                                        {tree.tree_species?.name || 'Unknown Tree Type'}
                                                    </h3>
                                                </div>
                                                <span
                                                    className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ${
                                                        isVerified
                                                            ? 'bg-emerald-100 text-emerald-800'
                                                            : 'bg-amber-100 text-amber-800'
                                                    }`}
                                                >
                                                    {isVerified ? (
                                                        <>
                                                            <CheckCircle2 className="h-3 w-3" /> Verified
                                                        </>
                                                    ) : (
                                                        <>
                                                            <Clock className="h-3 w-3" /> Unverified
                                                        </>
                                                    )}
                                                </span>
                                            </div>
                                            {tree.tree_species?.scientific_name && (
                                                <p
                                                    className={`mt-0.5 text-xs italic ${
                                                        isVerified ? 'text-emerald-700' : 'text-amber-700'
                                                    }`}
                                                >
                                                    {tree.tree_species.scientific_name}
                                                </p>
                                            )}
                                        </div>

                                        <div className="mb-3 grid grid-cols-1 gap-2 text-sm">
                                            <div className="flex items-start">
                                                <PinIcon className="mr-2 mt-0.5 h-4 w-4 flex-shrink-0 text-gray-500" />
                                                <div className="flex flex-col">
                                                    <span className="font-medium text-gray-700">Coordinates:</span>
                                                    <span className="truncate text-gray-600">
                                                        {lat.toFixed(4)}, {lng.toFixed(4)}
                                                    </span>
                                                </div>
                                            </div>

                                            {tree.tree_condition?.name && (
                                                <div className="flex items-start">
                                                    <Info className="mr-2 mt-0.5 h-4 w-4 flex-shrink-0 text-gray-500" />
                                                    <div className="flex flex-col">
                                                        <span className="font-medium text-gray-700">Condition:</span>
                                                        <span className="text-gray-600">{tree.tree_condition.name}</span>
                                                        {tree.tree_condition?.description && (
                                                            <span className="mt-0.5 text-xs text-gray-500">
                                                                {tree.tree_condition.description}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            )}

                                            <div className="flex items-start">
                                                <Ruler className="mr-2 mt-0.5 h-4 w-4 flex-shrink-0 text-gray-500" />
                                                <div className="flex flex-col">
                                                    <span className="font-medium text-gray-700">Measurements:</span>
                                                    {isQaMode ? (
                                                        <span className="text-gray-600">
                                                            {approvedCount} approved · {pendingCount} pending · {rejectedCount} rejected
                                                        </span>
                                                    ) : (
                                                        <span className="text-gray-600">
                                                            {approvedCount} verified
                                                            {ownPendingCount > 0 ? ` · ${ownPendingCount} your pending` : ''}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="flex items-start">
                                                <Calendar className="mr-2 mt-0.5 h-4 w-4 flex-shrink-0 text-gray-500" />
                                                <div className="flex flex-col">
                                                    <span className="font-medium text-gray-700">Added:</span>
                                                    <span className="text-gray-600">{new Date(tree.created_at).toLocaleDateString()}</span>
                                                </div>
                                            </div>

                                            <div className="flex items-start">
                                                <User className="mr-2 mt-0.5 h-4 w-4 flex-shrink-0 text-gray-500" />
                                                <div className="flex flex-col">
                                                    <span className="font-medium text-gray-700">Created by:</span>
                                                    <span className="text-gray-600">{tree.user?.username || 'Unknown'}</span>
                                                </div>
                                            </div>
                                        </div>

                                        <Link
                                            href={isQaMode ? `/trees/${tree.id}?view=qa` : route('trees.show', { tree: tree.id })}
                                            className="mt-2 inline-flex w-full items-center justify-center rounded-md bg-green-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
                                        >
                                            <FileText className="mr-2 h-4 w-4" />
                                            {isQaMode ? 'Inspect Tree (QA)' : 'View Tree Details'}
                                        </Link>
                                    </div>
                                </Popup>
                            </Marker>
                        );
                    })}

                    {/* Component to handle map events */}
                    <MapEvents onLocationSelect={handleLocationSelect} />
                    <MapResizer />
                </MapContainer>
            </div>

            {/* Display the current coordinates and accuracy if available */}
            <div className="mt-2 flex-shrink-0 text-sm text-muted-foreground">
                <div className="truncate">
                    Selected coordinates: {location.lat.toFixed(6)}, {location.lng.toFixed(6)}
                </div>
                <div className="truncate">Accuracy: {accuracy !== null ? accuracy.toFixed(2) + 'meters' : 'Manual selection'}</div>
            </div>
        </div>
    );
}
