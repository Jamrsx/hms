import { Form, Head } from '@inertiajs/react';
import HotelSettingController from '@/actions/App/Http/Controllers/Setup/HotelSettingController';
import { Page } from '@/components/hms/page';
import InputError from '@/components/input-error';
import SetupNav from '@/components/setup-nav';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formCardClass } from '@/lib/styles';

export default function Hotel({
    setting,
    defaultPhotoAreas,
}: {
    setting: {
        name: string | null;
        address: string | null;
        photo_areas: string | null;
    };
    defaultPhotoAreas: string;
}) {
    return (
        <>
            <Head title="Hotel" />
            <Page
                title="Setup"
                description="Floors, categories, rooms and hotel details"
            >
                <SetupNav />

                <Form
                    {...HotelSettingController.update.form()}
                    options={{ preserveScroll: true }}
                    className={formCardClass}
                >
                    {({ processing, errors, recentlySuccessful }) => (
                        <>
                            <div className="grid content-start gap-2">
                                <Label htmlFor="name">Hotel name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    defaultValue={setting.name ?? ''}
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid content-start gap-2">
                                <Label htmlFor="address">Address</Label>
                                <Input
                                    id="address"
                                    name="address"
                                    defaultValue={setting.address ?? ''}
                                />
                                <InputError message={errors.address} />
                            </div>
                            <div className="grid content-start gap-2 md:col-span-2">
                                <Label htmlFor="photo_areas">Photo areas</Label>
                                <Input
                                    id="photo_areas"
                                    name="photo_areas"
                                    defaultValue={setting.photo_areas ?? ''}
                                    placeholder={defaultPhotoAreas}
                                />
                                <p className="text-sm text-muted-foreground">
                                    The app suggests these areas for before and
                                    after photos. Separate them with commas.
                                    Leave empty to use: {defaultPhotoAreas}.
                                </p>
                                <InputError message={errors.photo_areas} />
                            </div>
                            <div className="flex items-center gap-4 md:col-span-2">
                                <Button type="submit" disabled={processing}>
                                    Save
                                </Button>
                                {recentlySuccessful && (
                                    <p className="text-sm text-muted-foreground">
                                        Saved
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                </Form>
            </Page>
        </>
    );
}
