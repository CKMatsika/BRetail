import React, { useEffect, useRef, useState } from "react";
import {
    MessageSquare,
    Plus,
    Send,
    Paperclip,
    MapPin,
    Video,
    Users,
    UserPlus,
    Radio,
    FileText,
    RefreshCw,
} from "lucide-react";

type ChatParticipant = {
    id: number;
    participant_type: "user" | "transporter";
    participant_id: number;
    display_name: string;
    role_label: string;
};

type ChatChannel = {
    id: number;
    channel_type: "direct" | "group" | "trip_group" | "broadcast";
    name: string;
    load_id?: number | null;
    conference_room_id?: string | null;
    conference_url?: string | null;
    call_active: boolean;
    participants: ChatParticipant[];
};

type ChatMessage = {
    id: number;
    channel_id: number;
    sender_type: "user" | "transporter";
    sender_id: number;
    sender_name: string;
    message_type: "text" | "image" | "video" | "audio" | "file" | "location" | "call_broadcast";
    body?: string | null;
    attachment_name?: string | null;
    attachment_mime?: string | null;
    attachment_url?: string | null;
    has_attachment: boolean;
    latitude?: number | null;
    longitude?: number | null;
    maps_url?: string | null;
    call_url?: string | null;
    created_at?: string;
};

type ChatPayload = {
    channels: ChatChannel[];
    active_channel: ChatChannel | null;
    messages: ChatMessage[];
    staff: Array<{ id: number; name: string; email: string }>;
    drivers: Array<{ id: number; transporter_code: string; company_name: string; contact_name: string; phone: string }>;
    loads: Array<{ id: number; load_number: string; origin: string; destination: string; assigned_driver_name?: string }>;
};

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || "";

export default function TeamChatHub() {
    const [data, setData] = useState<ChatPayload | null>(null);
    const [activeId, setActiveId] = useState<number | null>(null);
    const [showNew, setShowNew] = useState(false);
    const [showAddMember, setShowAddMember] = useState(false);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const [body, setBody] = useState("");
    const [file, setFile] = useState<File | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const bottomRef = useRef<HTMLDivElement | null>(null);

    const [newForm, setNewForm] = useState({
        channel_type: "trip_group" as ChatChannel["channel_type"],
        name: "",
        load_id: "",
        driver_ids: [] as number[],
        user_ids: [] as number[],
    });

    const [addMember, setAddMember] = useState({
        participant_type: "transporter" as "transporter" | "user",
        participant_id: "",
    });

    const loadChat = async (channelId?: number | null, silent = false) => {
        try {
            const q = channelId ? `?channel_id=${channelId}` : "";
            const res = await fetch(`/chat/data${q}`, { headers: { Accept: "application/json" } });
            if (!res.ok) return;
            const json: ChatPayload = await res.json();
            setData(json);
            if (!channelId && json.active_channel) {
                setActiveId(json.active_channel.id);
            }
        } catch {
            if (!silent) setError("Could not load chat channels.");
        }
    };

    useEffect(() => {
        loadChat(activeId);
    }, [activeId]);

    useEffect(() => {
        const timer = window.setInterval(() => {
            loadChat(activeId, true);
        }, 5000);
        return () => window.clearInterval(timer);
    }, [activeId]);

    const createChannel = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const res = await fetch("/chat/channels", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
                body: JSON.stringify({
                    channel_type: newForm.channel_type,
                    name: newForm.name,
                    load_id: newForm.channel_type === "trip_group" && newForm.load_id ? Number(newForm.load_id) : null,
                    driver_ids: newForm.driver_ids,
                    user_ids: newForm.user_ids,
                }),
            });
            const json = await res.json();
            if (!res.ok) {
                setError(json.message || "Could not create channel.");
            } else {
                setShowNew(false);
                setNewForm({ channel_type: "trip_group", name: "", load_id: "", driver_ids: [], user_ids: [] });
                setActiveId(json.channel?.id ?? null);
                setNotice("Chat channel created.");
                await loadChat(json.channel?.id ?? null);
            }
        } finally {
            setBusy(false);
        }
    };

    const handleAddParticipant = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeId || !addMember.participant_id) return;
        setBusy(true);
        setError(null);
        try {
            const res = await fetch(`/chat/channels/${activeId}/participants`, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
                body: JSON.stringify({
                    participant_type: addMember.participant_type,
                    participant_id: Number(addMember.participant_id),
                }),
            });
            const json = await res.json();
            if (!res.ok) {
                setError(json.message || "Could not add member.");
            } else {
                setShowAddMember(false);
                setAddMember({ participant_type: "transporter", participant_id: "" });
                setNotice("Member added to chat.");
                await loadChat(activeId);
            }
        } finally {
            setBusy(false);
        }
    };

    const sendTextOrMedia = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeId || (!body.trim() && !file)) return;
        setBusy(true);
        setError(null);
        try {
            const fd = new FormData();
            if (body.trim()) fd.append("body", body.trim());
            if (file) fd.append("attachment", file);
            const res = await fetch(`/chat/channels/${activeId}/messages`, {
                method: "POST",
                headers: { Accept: "application/json", "X-CSRF-TOKEN": csrf() },
                body: fd,
            });
            const json = await res.json();
            if (!res.ok) {
                setError(json.message || "Message failed to send.");
            } else {
                setBody("");
                setFile(null);
                if (fileInputRef.current) fileInputRef.current.value = "";
                await loadChat(activeId);
                bottomRef.current?.scrollIntoView({ behavior: "smooth" });
            }
        } finally {
            setBusy(false);
        }
    };

    const sendLocationPin = () => {
        if (!activeId) return;
        const postCoords = async (lat: number, lng: number) => {
            setBusy(true);
            setError(null);
            try {
                const res = await fetch(`/chat/channels/${activeId}/messages`, {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf(),
                    },
                    body: JSON.stringify({
                        message_type: "location",
                        latitude: lat,
                        longitude: lng,
                        body: `Pinned GPS Location (${lat.toFixed(5)}, ${lng.toFixed(5)})`,
                    }),
                });
                if (res.ok) {
                    setNotice("Pinpoint GPS location shared.");
                    await loadChat(activeId);
                }
            } finally {
                setBusy(false);
            }
        };

        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                (pos) => postCoords(pos.coords.latitude, pos.coords.longitude),
                () => setError("Location permission denied in browser. Please allow GPS access to share your pin."),
                { enableHighAccuracy: true, timeout: 8000 }
            );
        } else {
            setError("Geolocation is not supported in this browser.");
        }
    };

    const startConferenceCall = async () => {
        if (!activeId) return;
        setBusy(true);
        setError(null);
        try {
            const res = await fetch(`/chat/channels/${activeId}/messages`, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrf(),
                },
                body: JSON.stringify({
                    message_type: "call_broadcast",
                    body: "Started a live Video / Conference Broadcast Call. Click below to join!",
                }),
            });
            const json = await res.json();
            if (res.ok) {
                setNotice("Live Video / Conference Call started and broadcast to all members!");
                await loadChat(activeId);
                if (json.message?.call_url) {
                    window.open(json.message.call_url, "_blank", "noopener,noreferrer");
                }
            }
        } finally {
            setBusy(false);
        }
    };

    const toggleId = (list: number[], id: number) =>
        list.includes(id) ? list.filter((x) => x !== id) : [...list, id];

    const active = data?.active_channel ?? null;

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: "0.75rem" }}>
            {error && <div className="notice error">{error}</div>}
            {notice && <div className="notice success">{notice}</div>}

            <div style={{ display: "grid", gridTemplateColumns: "minmax(250px, 310px) 1fr", gap: "1rem", alignItems: "start" }}>
                {/* Left Sidebar: Channels & Creator */}
                <section className="panel" style={{ padding: "0.9rem" }}>
                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: "0.75rem" }}>
                        <strong style={{ display: "flex", alignItems: "center", gap: 6 }}>
                            <MessageSquare size={17} /> In-House Comms
                        </strong>
                        <button className="primary" style={{ padding: "5px 9px", fontSize: 12 }} onClick={() => setShowNew(!showNew)}>
                            <Plus size={14} /> New Chat
                        </button>
                    </div>

                    {showNew && (
                        <form onSubmit={createChannel} style={{ display: "flex", flexDirection: "column", gap: "0.55rem", padding: "0.7rem", background: "#f8faf9", borderRadius: 8, border: "1px solid #d9e4df", marginBottom: "0.75rem" }}>
                            <label className="field">
                                Chat Type
                                <select
                                    value={newForm.channel_type}
                                    onChange={(e) => setNewForm({ ...newForm, channel_type: e.target.value as ChatChannel["channel_type"] })}
                                >
                                    <option value="trip_group">Trip Group Chat (Linked to Load)</option>
                                    <option value="group">Custom Group Chat</option>
                                    <option value="direct">Direct Chat (1-on-1)</option>
                                    <option value="broadcast">Fleet Broadcast Channel</option>
                                </select>
                            </label>

                            {newForm.channel_type === "trip_group" && (data?.loads?.length ?? 0) > 0 && (
                                <label className="field">
                                    Link Load / Trip
                                    <select
                                        value={newForm.load_id}
                                        onChange={(e) => {
                                            const l = data?.loads.find((x) => String(x.id) === e.target.value);
                                            setNewForm({
                                                ...newForm,
                                                load_id: e.target.value,
                                                name: l ? `Trip ${l.load_number}: ${l.origin} → ${l.destination}` : newForm.name,
                                            });
                                        }}
                                    >
                                        <option value="">-- Select Load --</option>
                                        {data?.loads.map((l) => (
                                            <option key={l.id} value={l.id}>
                                                {l.load_number} ({l.origin} → {l.destination})
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}

                            <label className="field">
                                Channel / Group Name
                                <input
                                    required
                                    value={newForm.name}
                                    onChange={(e) => setNewForm({ ...newForm, name: e.target.value })}
                                    placeholder="e.g. Beitbridge Convoy or Driver Tawanda"
                                />
                            </label>

                            {(data?.drivers?.length ?? 0) > 0 && (
                                <div style={{ fontSize: 12 }}>
                                    <strong>Add Drivers / Transporters:</strong>
                                    <div style={{ maxHeight: 100, overflowY: "auto", marginTop: 4, display: "flex", flexDirection: "column", gap: 3 }}>
                                        {data?.drivers.map((d) => (
                                            <label key={d.id} style={{ display: "flex", alignItems: "center", gap: 6, cursor: "pointer" }}>
                                                <input
                                                    type="checkbox"
                                                    checked={newForm.driver_ids.includes(d.id)}
                                                    onChange={() => setNewForm({ ...newForm, driver_ids: toggleId(newForm.driver_ids, d.id) })}
                                                />
                                                <span>{d.contact_name} ({d.company_name})</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {(data?.staff?.length ?? 0) > 0 && (
                                <div style={{ fontSize: 12 }}>
                                    <strong>Add Management / Staff:</strong>
                                    <div style={{ maxHeight: 90, overflowY: "auto", marginTop: 4, display: "flex", flexDirection: "column", gap: 3 }}>
                                        {data?.staff.map((u) => (
                                            <label key={u.id} style={{ display: "flex", alignItems: "center", gap: 6, cursor: "pointer" }}>
                                                <input
                                                    type="checkbox"
                                                    checked={newForm.user_ids.includes(u.id)}
                                                    onChange={() => setNewForm({ ...newForm, user_ids: toggleId(newForm.user_ids, u.id) })}
                                                />
                                                <span>{u.name}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <button className="primary" type="submit" disabled={busy}>Create Channel</button>
                        </form>
                    )}

                    <div style={{ display: "flex", flexDirection: "column", gap: "0.4rem", maxHeight: 460, overflowY: "auto" }}>
                        {(data?.channels ?? []).length === 0 ? (
                            <p className="muted" style={{ fontSize: 13 }}>No chats yet. Click <strong>+ New Chat</strong> to start a Driver chat, Trip Group, or Fleet Broadcast.</p>
                        ) : (
                            data?.channels.map((c) => (
                                <button
                                    key={c.id}
                                    onClick={() => setActiveId(c.id)}
                                    style={{
                                        textAlign: "left",
                                        padding: "0.65rem 0.75rem",
                                        borderRadius: 8,
                                        border: active?.id === c.id ? "1.5px solid #0d5c46" : "1px solid #e2eae6",
                                        background: active?.id === c.id ? "#e9f6f0" : "#fff",
                                        cursor: "pointer",
                                    }}
                                >
                                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", gap: 6 }}>
                                        <strong style={{ fontSize: 13.5, color: "#0b261f" }}>{c.name}</strong>
                                        {c.call_active && (
                                            <span style={{ fontSize: 10, padding: "2px 6px", borderRadius: 999, background: "#dcfce7", color: "#166534", fontWeight: 700 }}>
                                                LIVE CALL
                                            </span>
                                        )}
                                    </div>
                                    <div style={{ fontSize: 11, color: "#64748b", marginTop: 3, display: "flex", justifyContent: "space-between" }}>
                                        <span>{c.channel_type.replace("_", " ").toUpperCase()}</span>
                                        <span>{c.participants.length} member(s)</span>
                                    </div>
                                </button>
                            ))
                        )}
                    </div>
                </section>

                {/* Right Pane: Active Thread */}
                <section className="panel" style={{ padding: "0.9rem", display: "flex", flexDirection: "column", minHeight: 540 }}>
                    {!active ? (
                        <div style={{ margin: "auto", textAlign: "center", color: "#64748b", padding: "2rem" }}>
                            <MessageSquare size={36} style={{ opacity: 0.4, marginBottom: 8 }} />
                            <p>Select a channel on the left or create a new Driver / Trip Group chat.</p>
                        </div>
                    ) : (
                        <>
                            {/* Thread Header */}
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8, paddingBottom: "0.75rem", borderBottom: "1px solid #e2eae6" }}>
                                <div>
                                    <strong style={{ fontSize: 16 }}>{active.name}</strong>
                                    <div className="muted" style={{ fontSize: 12, display: "flex", alignItems: "center", gap: 6, flexWrap: "wrap", marginTop: 2 }}>
                                        <Users size={13} />
                                        {active.participants.map((p) => p.display_name).join(", ") || "All Drivers (Broadcast)"}
                                    </div>
                                </div>
                                <div style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                                    <button className="secondary" style={{ fontSize: 12, padding: "6px 10px" }} onClick={() => setShowAddMember(!showAddMember)}>
                                        <UserPlus size={14} /> Add Driver / Staff
                                    </button>
                                    <button className="primary" style={{ fontSize: 12, padding: "6px 10px", background: "#0d5c46" }} onClick={startConferenceCall} disabled={busy}>
                                        <Video size={14} /> Start Video / Conference Call
                                    </button>
                                    <button className="secondary" style={{ fontSize: 12, padding: "6px 8px" }} onClick={() => loadChat(active.id)} title="Refresh">
                                        <RefreshCw size={14} />
                                    </button>
                                </div>
                            </div>

                            {showAddMember && (
                                <form onSubmit={handleAddParticipant} style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "end", padding: "0.65rem", background: "#f8faf9", borderRadius: 8, marginTop: "0.6rem", border: "1px solid #d9e4df" }}>
                                    <label className="field" style={{ flex: "0 0 160px" }}>
                                        Member Type
                                        <select
                                            value={addMember.participant_type}
                                            onChange={(e) => setAddMember({ participant_type: e.target.value as "transporter" | "user", participant_id: "" })}
                                        >
                                            <option value="transporter">Driver / Transporter</option>
                                            <option value="user">Management / Staff</option>
                                        </select>
                                    </label>
                                    <label className="field" style={{ flex: 1, minWidth: 180 }}>
                                        Select Person
                                        <select
                                            required
                                            value={addMember.participant_id}
                                            onChange={(e) => setAddMember({ ...addMember, participant_id: e.target.value })}
                                        >
                                            <option value="">-- Choose --</option>
                                            {addMember.participant_type === "transporter"
                                                ? data?.drivers.map((d) => (
                                                      <option key={d.id} value={d.id}>{d.contact_name} ({d.company_name})</option>
                                                  ))
                                                : data?.staff.map((u) => (
                                                      <option key={u.id} value={u.id}>{u.name} ({u.email})</option>
                                                  ))}
                                        </select>
                                    </label>
                                    <button className="primary" type="submit" disabled={busy}>Add to Chat</button>
                                </form>
                            )}

                            {/* Messages List */}
                            <div style={{ flex: 1, overflowY: "auto", maxHeight: 370, padding: "0.85rem 0.25rem", display: "flex", flexDirection: "column", gap: "0.65rem" }}>
                                {(data?.messages ?? []).length === 0 ? (
                                    <p className="muted" style={{ textAlign: "center", fontSize: 13, marginTop: "2rem" }}>
                                        No messages yet. Send a message, attach a photo/video/voice note, pin a GPS location, or start a live video call.
                                    </p>
                                ) : (
                                    data?.messages.map((m) => {
                                        const isMgmt = m.sender_type === "user";
                                        return (
                                            <div
                                                key={m.id}
                                                style={{
                                                    alignSelf: isMgmt ? "flex-end" : "flex-start",
                                                    maxWidth: "80%",
                                                    background: isMgmt ? "#e9f6f0" : "#f1f5f9",
                                                    border: isMgmt ? "1px solid #b9e3d0" : "1px solid #e2e8f0",
                                                    borderRadius: 10,
                                                    padding: "0.6rem 0.85rem",
                                                }}
                                            >
                                                <div style={{ fontSize: 11, fontWeight: 700, color: isMgmt ? "#0d5c46" : "#334155", marginBottom: 4, display: "flex", justifyContent: "space-between", gap: 12 }}>
                                                    <span>{m.sender_name} · {isMgmt ? "Management" : "Driver"}</span>
                                                    <span style={{ fontWeight: 400, color: "#64748b" }}>{m.created_at}</span>
                                                </div>

                                                {m.body && <div style={{ fontSize: 13.5, whiteSpace: "pre-wrap" }}>{m.body}</div>}

                                                {m.message_type === "image" && m.attachment_url && (
                                                    <a href={m.attachment_url} target="_blank" rel="noreferrer">
                                                        <img src={m.attachment_url} alt={m.attachment_name || "Image"} style={{ maxWidth: 260, maxHeight: 220, borderRadius: 8, marginTop: 6, display: "block" }} />
                                                    </a>
                                                )}

                                                {m.message_type === "video" && m.attachment_url && (
                                                    <video controls src={m.attachment_url} style={{ maxWidth: 280, borderRadius: 8, marginTop: 6, display: "block" }} />
                                                )}

                                                {m.message_type === "audio" && m.attachment_url && (
                                                    <audio controls src={m.attachment_url} style={{ marginTop: 6, maxWidth: 260 }} />
                                                )}

                                                {m.message_type === "file" && m.attachment_url && (
                                                    <a
                                                        href={m.attachment_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        style={{ display: "inline-flex", alignItems: "center", gap: 6, marginTop: 6, padding: "5px 10px", background: "#fff", borderRadius: 6, border: "1px solid #cbd5e1", textDecoration: "none", fontSize: 12.5, color: "#0f172a" }}
                                                    >
                                                        <FileText size={14} /> {m.attachment_name || "Download Attachment"}
                                                    </a>
                                                )}

                                                {m.message_type === "location" && m.maps_url && (
                                                    <a
                                                        href={m.maps_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        style={{ display: "inline-flex", alignItems: "center", gap: 6, marginTop: 6, padding: "6px 10px", background: "#fff", borderRadius: 6, border: "1px solid #0d5c46", color: "#0d5c46", fontWeight: 600, textDecoration: "none", fontSize: 12.5 }}
                                                    >
                                                        <MapPin size={14} /> Open Pinpoint Location on Map ({m.latitude?.toFixed(4)}, {m.longitude?.toFixed(4)})
                                                    </a>
                                                )}

                                                {m.message_type === "call_broadcast" && m.call_url && (
                                                    <a
                                                        href={m.call_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        style={{ display: "inline-flex", alignItems: "center", gap: 6, marginTop: 8, padding: "7px 12px", background: "#0d5c46", color: "#fff", borderRadius: 6, fontWeight: 700, textDecoration: "none", fontSize: 12.5 }}
                                                    >
                                                        <Radio size={14} /> Join Live Video / Conference Call
                                                    </a>
                                                )}
                                            </div>
                                        );
                                    })
                                )}
                                <div ref={bottomRef} />
                            </div>

                            {/* Composer */}
                            <form onSubmit={sendTextOrMedia} style={{ borderTop: "1px solid #e2eae6", paddingTop: "0.7rem", display: "flex", flexDirection: "column", gap: "0.5rem" }}>
                                {file && (
                                    <div style={{ fontSize: 12, color: "#0d5c46", display: "flex", justifyContent: "space-between", background: "#e9f6f0", padding: "4px 8px", borderRadius: 6 }}>
                                        <span>Attached: <strong>{file.name}</strong> ({(file.size / 1024).toFixed(0)} KB)</span>
                                        <button type="button" onClick={() => { setFile(null); if (fileInputRef.current) fileInputRef.current.value = ""; }} style={{ border: "none", background: "transparent", cursor: "pointer", color: "#991b1b" }}>Remove</button>
                                    </div>
                                )}
                                <div style={{ display: "flex", gap: 6, alignItems: "center", flexWrap: "wrap" }}>
                                    <input
                                        ref={fileInputRef}
                                        type="file"
                                        accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt"
                                        style={{ display: "none" }}
                                        onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                                    />
                                    <button type="button" className="secondary" style={{ padding: "8px 10px" }} onClick={() => fileInputRef.current?.click()} title="Attach file, image, video, or audio">
                                        <Paperclip size={16} />
                                    </button>
                                    <button type="button" className="secondary" style={{ padding: "8px 10px" }} onClick={sendLocationPin} disabled={busy} title="Share Pinpoint GPS Location">
                                        <MapPin size={16} />
                                    </button>
                                    <input
                                        style={{ flex: 1, minWidth: 180, padding: "8px 10px", borderRadius: 6, border: "1px solid #cbd5e1" }}
                                        placeholder="Type message to driver / group..."
                                        value={body}
                                        onChange={(e) => setBody(e.target.value)}
                                    />
                                    <button type="submit" className="primary" disabled={busy || (!body.trim() && !file)}>
                                        <Send size={15} /> Send
                                    </button>
                                </div>
                            </form>
                        </>
                    )}
                </section>
            </div>
        </div>
    );
}
